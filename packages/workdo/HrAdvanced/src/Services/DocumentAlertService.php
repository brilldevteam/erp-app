<?php

namespace Workdo\HrAdvanced\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentAlert;
use Workdo\HrAdvanced\Services\Notifications\EmailDelivery;

/**
 * Document expiry alerts. For every current document with an expiry date the days to expiry are worked out and the alert threshold that
 * applies today is the smallest one of the type's alert_days (default 90, 60, 30) plus 0 that is >= the days left (expired = 0).
 *   - HR users (permission manage-hr-advanced in that company, and allowed to see the employee's establishment) get every threshold.
 *   - At the 30 day threshold the employee's own user and the direct superior's user are notified too.
 * hra_document_alerts (unique document + threshold + recipient type + recipient) makes sure nobody is told twice for the same threshold.
 * The notification is the hra_document_alerts row itself (in-app list, GET hra.alerts.index); a new row is also e-mailed when HR switched
 * e-mail on (Notifications\EmailDelivery, once per new row).
 */
class DocumentAlertService
{
    /** @return array{documents:int, sent:int, skipped:int, items: array<int, array>} */
    public function run(?int $companyId = null, bool $dryRun = false): array
    {
        $result = ['documents' => 0, 'sent' => 0, 'skipped' => 0, 'items' => []];
        $companies = HrDocument::query()->when($companyId, fn ($q) => $q->where('created_by', $companyId))->distinct()->pluck('created_by');

        foreach ($companies as $cid) {
            $this->runCompany((int) $cid, $dryRun, $result);
        }

        return $result;
    }

    private function runCompany(int $cid, bool $dryRun, array &$result): void
    {
        $hrUsers = $this->hrUsers($cid);
        $today = now()->startOfDay();

        HrDocument::forCompany($cid)->current()->whereNotNull('expiry_date')
            ->with(['type:id,name_en,name_ar,alert_days,is_active', 'employee:id,employee_id,user_id,created_by'])
            ->orderBy('id')
            ->chunkById(200, function ($documents) use ($cid, $today, $hrUsers, $dryRun, &$result) {
                foreach ($documents as $doc) {
                    if (!$doc->employee || (int) $doc->employee->created_by !== $cid || !$doc->type || !$doc->type->is_active) {
                        continue;
                    }
                    $days = (int) $today->diffInDays($doc->expiry_date->copy()->startOfDay(), false);
                    $threshold = $this->thresholdFor($days, $doc->type->alert_days ?: [90, 60, 30]);
                    if ($threshold === null) {
                        continue;
                    }
                    $result['documents']++;
                    $profile = DB::table('hra_employee_profiles')->where('employee_id', $doc->employee_id)->where('created_by', $cid)->first(['establishment_id', 'superior_employee_id', 'status']);
                    if ($profile && in_array($profile->status, \Workdo\HrAdvanced\Models\HrEmployeeProfile::FORMER, true)) {
                        continue; // people who left get no renewal alerts
                    }
                    $label = $this->label($doc->employee);

                    foreach ($this->recipients($cid, $doc, $threshold, $profile, $hrUsers) as [$type, $user]) {
                        $item = ['document_id' => $doc->id, 'employee' => $label, 'threshold' => $threshold, 'recipient_type' => $type, 'user_id' => $user->id];
                        if (HrDocumentAlert::where(['document_id' => $doc->id, 'threshold_days' => $threshold, 'recipient_type' => $type, 'recipient_user_id' => $user->id])->exists()) {
                            $result['skipped']++;
                            continue;
                        }
                        $result['items'][] = $item;
                        if ($dryRun) {
                            $result['sent']++;
                            continue;
                        }
                        try {
                            // The alert row is the in-app notification (AlertController lists it for the recipient).
                            HrDocumentAlert::createForCompany($cid, [
                                'document_id' => $doc->id, 'employee_id' => $doc->employee_id, 'threshold_days' => $threshold,
                                'recipient_type' => $type, 'recipient_user_id' => $user->id, 'sent_at' => now(),
                            ]);
                            $result['sent']++;
                            $expired = $days < 0;
                            EmailDelivery::notify($cid, 'document_expiry', (int) $user->id, [
                                'employee_id' => $doc->employee_id,
                                'detail_en' => ($doc->type->name_en ?? 'Document') . ($expired ? ' expired on ' : ' expires on ') . $doc->expiry_date->format('Y-m-d'),
                                'detail_ar' => ($doc->type->name_ar ?: ($doc->type->name_en ?? 'مستند')) . ($expired ? ' انتهى في ' : ' ينتهي في ') . $doc->expiry_date->format('Y-m-d'),
                            ]);
                        } catch (QueryException $e) {
                            if (!in_array($e->getCode(), ['23000', 23000], false)) {
                                throw $e;
                            }
                            $result['skipped']++; // another run recorded it first
                        }
                    }
                }
            });
    }

    /** Smallest alert day >= days left (0 is always an alert day); null when it is too early. */
    public function thresholdFor(int $daysLeft, array $alertDays): ?int
    {
        $levels = collect($alertDays)->map(fn ($d) => (int) $d)->push(0)->unique()->sort()->values();
        if ($daysLeft < 0) {
            return 0;
        }

        return $levels->first(fn ($level) => $level >= $daysLeft);
    }

    /** @return array<int, array{0:string, 1:User}> */
    private function recipients(int $cid, HrDocument $doc, int $threshold, ?object $profile, $hrUsers): array
    {
        $out = [];
        foreach ($hrUsers as $user) {
            if (EstablishmentScope::allows($user, $cid, $profile->establishment_id ?? null)) {
                $out[] = ['hr', $user];
            }
        }
        if ($threshold === 30) {
            $employeeUser = $doc->employee->user_id ? User::where('created_by', $cid)->where('is_disable', 0)->find($doc->employee->user_id) : null;
            if ($employeeUser) {
                $out[] = ['employee', $employeeUser];
            }
            if ($profile?->superior_employee_id) {
                $superiorUserId = DB::table('employees')->where('id', $profile->superior_employee_id)->where('created_by', $cid)->value('user_id');
                $superiorUser = $superiorUserId ? User::where('created_by', $cid)->where('is_disable', 0)->find($superiorUserId) : null;
                if ($superiorUser) {
                    $out[] = ['superior', $superiorUser];
                }
            }
        }

        return $out;
    }

    private function hrUsers(int $cid)
    {
        return User::where(fn ($q) => $q->where('id', $cid)->orWhere('created_by', $cid))
            ->where('is_disable', 0)->whereNotIn('type', ['client', 'vendor'])->get()
            ->filter(fn (User $u) => $u->can('manage-hr-advanced'))->values();
    }

    private function label($employee): string
    {
        $name = $employee->user_id ? DB::table('users')->where('id', $employee->user_id)->value('name') : null;

        return trim(($name ?: '') . ' (' . $employee->employee_id . ')');
    }
}
