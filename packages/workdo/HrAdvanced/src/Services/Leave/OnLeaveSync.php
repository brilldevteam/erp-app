<?php

namespace Workdo\HrAdvanced\Services\Leave;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveAlert;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Services\EstablishmentScope;

/**
 * Keeps the employee profile status and the leave alerts in step with the leave records. Idempotent: running it twice changes nothing.
 *
 * Profile status (written through Eloquent so the audit log fires):
 *  - an approved leave that has started and has no return recorded puts a "working" profile on `on_leave`
 *  - a profile on `on_leave` with no such leave goes back to `working` (only for employees that have leave records)
 *  - other statuses (absconded, under_cancellation, cancelled, transferred) are never touched
 * Alerts (hra_leave_alerts, once per leave + type + recipient): due_back (end date within 14 days), overdue (end date passed, return not
 * recorded), expiry_overlap (QID or passport expires on/before the end of an open leave). Imported history raises no alerts.
 */
class OnLeaveSync
{
    public const DUE_BACK_DAYS = 14;

    /** @return array{set_on_leave:int, set_working:int, alerts:int, items: array<int, array>} */
    public function run(?int $companyId = null, ?Carbon $today = null, bool $dryRun = false): array
    {
        $result = ['set_on_leave' => 0, 'set_working' => 0, 'alerts' => 0, 'items' => []];
        $companies = HrLeaveDetail::query()->when($companyId, fn ($q) => $q->where('created_by', $companyId))->distinct()->pluck('created_by');
        foreach ($companies as $cid) {
            $this->runCompany((int) $cid, ($today ?? now())->copy()->startOfDay(), $dryRun, $result);
        }

        return $result;
    }

    /** Status sync for one employee (used right after an approval or a re-joining). */
    public function syncEmployee(int $companyId, int $employeeId, ?Carbon $today = null): void
    {
        $result = ['set_on_leave' => 0, 'set_working' => 0, 'alerts' => 0, 'items' => []];
        $this->syncStatus($companyId, ($today ?? now())->copy()->startOfDay(), false, $result, $employeeId);
    }

    private function runCompany(int $cid, Carbon $today, bool $dryRun, array &$result): void
    {
        $this->syncStatus($cid, $today, $dryRun, $result, null);
        $this->alerts($cid, $today, $dryRun, $result);
    }

    private function syncStatus(int $cid, Carbon $today, bool $dryRun, array &$result, ?int $onlyEmployee): void
    {
        $active = HrLeaveDetail::forCompany($cid)->where('state', 'approved')->whereNull('returned_at')->whereNotIn('kind', LeaveRequestService::NO_REJOIN)
            ->whereHas('application', fn ($q) => $q->whereDate('start_date', '<=', $today->toDateString()))
            ->when($onlyEmployee, fn ($q) => $q->where('employee_id', $onlyEmployee))
            ->pluck('employee_id')->unique()->all();

        $profiles = HrEmployeeProfile::forCompany($cid)->when($onlyEmployee, fn ($q) => $q->where('employee_id', $onlyEmployee));
        // Employees that should be on leave but are marked working.
        (clone $profiles)->where('status', 'working')->whereIn('employee_id', $active ?: [0])->get()->each(function (HrEmployeeProfile $profile) use ($dryRun, &$result) {
            $result['items'][] = ['employee_id' => $profile->employee_id, 'change' => 'working->on_leave'];
            $result['set_on_leave']++;
            if (!$dryRun) {
                $profile->update(['status' => 'on_leave']);
            }
        });
        // Employees marked on leave with leave records but no open leave.
        $hasRecords = HrLeaveDetail::forCompany($cid)->whereIn('state', ['approved', 'ended'])->pluck('employee_id')->unique()->all();
        (clone $profiles)->where('status', 'on_leave')->whereIn('employee_id', $hasRecords ?: [0])->whereNotIn('employee_id', $active ?: [0])->get()
            ->each(function (HrEmployeeProfile $profile) use ($dryRun, &$result) {
                $result['items'][] = ['employee_id' => $profile->employee_id, 'change' => 'on_leave->working'];
                $result['set_working']++;
                if (!$dryRun) {
                    $profile->update(['status' => 'working']);
                }
            });
    }

    private function alerts(int $cid, Carbon $today, bool $dryRun, array &$result): void
    {
        $hr = $this->hrUsers($cid);
        $qid = HrDocumentType::forCompany($cid)->where('code', 'qid')->value('id');
        $passport = HrDocumentType::forCompany($cid)->where('code', 'passport')->value('id');

        HrLeaveDetail::forCompany($cid)->whereIn('state', ['requested', 'approved'])->where('is_imported', false)->whereNull('returned_at')
            ->whereNotIn('kind', LeaveRequestService::NO_REJOIN)->with('application:id,start_date,end_date')->orderBy('id')
            ->chunkById(200, function ($details) use ($cid, $today, $dryRun, $hr, $qid, $passport, &$result) {
                foreach ($details as $detail) {
                    $end = Carbon::parse($detail->application->end_date->format('Y-m-d'))->startOfDay();
                    $employeeId = (int) $detail->employee_id;
                    $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $employeeId)->first(['establishment_id', 'superior_employee_id']);
                    $todo = [];
                    if ($detail->state === 'approved') {
                        $daysLeft = (int) $today->diffInDays($end, false);
                        if ($daysLeft < 0) {
                            $todo[] = ['overdue', 0, true];
                        } elseif ($daysLeft <= self::DUE_BACK_DAYS) {
                            $todo[] = ['due_back', 0, true];
                        }
                    }
                    if ($end->gte($today)) {
                        foreach (array_filter([$qid, $passport]) as $typeId) {
                            $doc = HrDocument::forCompany($cid)->current()->where('employee_id', $employeeId)->where('document_type_id', $typeId)->whereNotNull('expiry_date')->first();
                            if ($doc && $doc->expiry_date->format('Y-m-d') <= $end->toDateString()) {
                                $todo[] = ['expiry_overlap', (int) $doc->id, false];
                            }
                        }
                    }
                    foreach ($todo as [$type, $ref, $withSuperior]) {
                        foreach ($this->recipients($cid, $profile, $hr, $withSuperior) as [$recipientType, $user]) {
                            $key = ['leave_application_id' => $detail->leave_application_id, 'alert_type' => $type, 'ref_id' => $ref, 'recipient_user_id' => $user->id];
                            if (HrLeaveAlert::where($key)->exists()) {
                                continue;
                            }
                            $result['alerts']++;
                            $result['items'][] = $key + ['recipient_type' => $recipientType, 'employee_id' => $employeeId];
                            if ($dryRun) {
                                continue;
                            }
                            try {
                                HrLeaveAlert::createForCompany($cid, $key + ['employee_id' => $employeeId, 'recipient_type' => $recipientType, 'sent_at' => now()]);
                                $details = [
                                    'overdue' => ['The employee has not returned from leave.', 'لم يعد الموظف من الإجازة.'],
                                    'due_back' => ['The employee is due back from leave soon.', 'يقترب موعد عودة الموظف من الإجازة.'],
                                    'expiry_overlap' => ['A document of the employee expires during the leave.', 'ينتهي مستند للموظف أثناء الإجازة.'],
                                ][$type] ?? ['Leave alert.', 'تنبيه إجازة.'];
                                \Workdo\HrAdvanced\Services\Notifications\EmailDelivery::notify($cid, $type === 'overdue' ? 'leave_overdue' : 'leave_due_back', (int) $user->id, [
                                    'employee_id' => $employeeId, 'detail_en' => $details[0], 'detail_ar' => $details[1],
                                ]);
                            } catch (QueryException $e) {
                                if (!in_array($e->getCode(), ['23000', 23000], false)) {
                                    throw $e;
                                }
                                $result['alerts']--;
                            }
                        }
                    }
                }
            });
    }

    /** @return array<int, array{0:string, 1:User}> */
    private function recipients(int $cid, ?HrEmployeeProfile $profile, Collection $hr, bool $withSuperior): array
    {
        $out = [];
        foreach ($hr as $user) {
            if (EstablishmentScope::allows($user, $cid, $profile?->establishment_id)) {
                $out[] = ['hr', $user];
            }
        }
        if ($withSuperior && $profile?->superior_employee_id) {
            $userId = DB::table('employees')->where('id', $profile->superior_employee_id)->where('created_by', $cid)->value('user_id');
            $superior = $userId ? User::where('created_by', $cid)->where('is_disable', 0)->find($userId) : null;
            if ($superior && !collect($out)->contains(fn ($r) => $r[1]->id === $superior->id)) {
                $out[] = ['superior', $superior];
            }
        }

        return $out;
    }

    private function hrUsers(int $cid): Collection
    {
        return User::where(fn ($q) => $q->where('id', $cid)->orWhere('created_by', $cid))
            ->where('is_disable', 0)->whereNotIn('type', ['client', 'vendor'])->get()
            ->filter(fn (User $u) => $u->can('view-hra-leave'))->values();
    }
}
