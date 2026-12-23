<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrWorkAlert;
use Workdo\HrAdvanced\Services\Notifications\EmailDelivery;
use Workdo\HrAdvanced\Services\Money\MoneySettings;
use Workdo\HrAdvanced\Services\Notifications\NotificationSettings;

/**
 * Work alerts (hra:work-alerts, in-app only; the hra_work_alerts row is the notification).
 *   clearance_overdue: an open task of a case in clearance is past its due date (the SLA date set when clearance opened) -> HR (manage-hra-exit), once per task.
 *   contract_end:      the current `contract` document expires within 30 days (once per document, so a missed day is caught the next day) -> HR (manage-hr-advanced) and the direct superior, once per document.
 *   probation_end:     probation ends within the company's alert days (default 30; probation end = the profile's own probation end date, else joining date + the
 *                      company setting probation_months; neither set = no alert) -> HR (manage-hr-advanced) and the direct superior, once per employee and end date.
 *   loan_arrears:      a scheduled instalment of an open loan is 2 or more months past its due month -> HR (manage-hra-loans), once per instalment.
 * HR recipients only get alerts about employees in their establishments. A source/threshold/recipient is never alerted twice (unique key).
 * Lookups are bulk: users and their establishment scope once per company, superiors joined in the candidate query, existing alerts checked per batch.
 */
class WorkAlertService
{
    public const ARREARS_MONTHS = 2;
    public const CONTRACT_DAYS = 30;

    /** @var array<string, array<int, User>> */
    private array $usersByPermission = [];
    /** @var array<int, array<int, int>|null> */
    private array $scopeByUser = [];

    /** @return array{due: int, sent: int, skipped: int, items: array<int, array>} */
    public function run(?int $companyId = null, bool $dryRun = false): array
    {
        $result = ['due' => 0, 'sent' => 0, 'skipped' => 0, 'items' => []];
        $this->usersByPermission = [];
        $this->scopeByUser = [];
        $companies = $companyId !== null ? collect([$companyId]) : DB::table('hra_employee_profiles')->distinct()->pluck('created_by');

        foreach ($companies as $cid) {
            $this->clearanceOverdue((int) $cid, $dryRun, $result);
            $this->contractEnd((int) $cid, $dryRun, $result);
            $this->probationEnd((int) $cid, $dryRun, $result);
            $this->loanArrears((int) $cid, $dryRun, $result);
        }

        return $result;
    }

    // ------------------------------------------------------------------ the three alert kinds

    private function clearanceOverdue(int $cid, bool $dry, array &$result): void
    {
        $today = now()->toDateString();
        $query = DB::table('hra_exit_tasks as t')
            ->join('hra_exit_cases as c', 'c.id', '=', 't.exit_case_id')->join('employees as e', 'e.id', '=', 'c.employee_id')
            ->where('t.created_by', $cid)->where('c.created_by', $cid)->where('e.created_by', $cid)
            ->where('t.status', 'open')->whereNotNull('t.due_date')->where('t.due_date', '<', $today)->where('c.status', 'clearance');
        $query = $this->withProfile($query, $cid)->select(['t.id as source_id', 'e.id as employee_id', 'e.employee_id as employee_no', 'c.id as case_id', 't.title', 't.due_date', 't.section', 'hp.establishment_id', 'sup.user_id as superior_user_id']);

        $query->chunkById(300, function ($rows) use ($cid, $dry, &$result) {
            $this->deliver($cid, 'clearance_overdue', 'exit_task', 'overdue', $rows, $dry, $result, [['hr', 'manage-hra-exit']],
                fn ($r) => ['exit_case_id' => (int) $r->case_id, 'task_title' => $r->title, 'section' => $r->section, 'due_date' => substr((string) $r->due_date, 0, 10), 'employee_no' => $r->employee_no]);
        }, 't.id', 'source_id');
    }

    private function contractEnd(int $cid, bool $dry, array &$result): void
    {
        $target = now()->addDays(self::CONTRACT_DAYS)->toDateString();
        $query = DB::table('hra_documents as d')
            ->join('hra_document_types as dt', 'dt.id', '=', 'd.document_type_id')->join('employees as e', 'e.id', '=', 'd.employee_id')
            ->where('d.created_by', $cid)->where('dt.created_by', $cid)->where('e.created_by', $cid)
            ->where('dt.code', 'contract')->where('d.is_current', true)->whereDate('d.expiry_date', '>=', now()->toDateString())->whereDate('d.expiry_date', '<=', $target);
        $query = $this->withProfile($query, $cid)
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', ['cancelled', 'transferred']))
            ->select(['d.id as source_id', 'e.id as employee_id', 'e.employee_id as employee_no', 'd.expiry_date', 'hp.establishment_id', 'sup.user_id as superior_user_id']);

        $query->chunkById(300, function ($rows) use ($cid, $dry, &$result) {
            $this->deliver($cid, 'contract_end', 'document', 'd' . self::CONTRACT_DAYS, $rows, $dry, $result, [['hr', 'manage-hr-advanced'], ['superior', null]],
                fn ($r) => ['document_id' => (int) $r->source_id, 'expiry_date' => substr((string) $r->expiry_date, 0, 10), 'employee_no' => $r->employee_no]);
        }, 'd.id', 'source_id');
    }

    private function probationEnd(int $cid, bool $dry, array &$result): void
    {
        $months = MoneySettings::number($cid, 'probation_months');
        $days = (int) (MoneySettings::number($cid, 'probation_alert_days') ?? self::CONTRACT_DAYS);
        $days = $days >= 1 && $days <= 180 ? $days : self::CONTRACT_DAYS;
        $today = now()->toDateString();
        $target = now()->addDays($days)->toDateString();
        $months = $months !== null && $months >= 1 && $months <= 24 ? (int) $months : null;
        // The profile's own date wins; otherwise joining date + the company months (when set).
        $end = $months !== null ? 'COALESCE(hp.probation_end_date, DATE_ADD(e.date_of_joining, INTERVAL ' . $months . ' MONTH))' : 'hp.probation_end_date';

        $query = DB::table('employees as e')->where('e.created_by', $cid);
        $query = $this->withProfile($query, $cid)
            ->whereRaw($end . ' >= ?', [$today])->whereRaw($end . ' <= ?', [$target])
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', HrEmployeeProfile::FORMER))
            ->select(['e.id as source_id', 'e.id as employee_id', 'e.employee_id as employee_no', DB::raw($end . ' as probation_end'), 'hp.establishment_id', 'sup.user_id as superior_user_id']);

        $query->chunkById(300, function ($rows) use ($cid, $dry, &$result) {
            foreach ($rows->groupBy(fn ($r) => substr((string) $r->probation_end, 0, 10)) as $endDate => $group) {
                // the threshold key carries the end date, so a changed end date is alerted again
                $this->deliver($cid, 'probation_end', 'employee', 'p' . str_replace('-', '', $endDate), $group, $dry, $result, [['hr', 'manage-hr-advanced'], ['superior', null]],
                    fn ($r) => ['probation_end_date' => $endDate, 'employee_no' => $r->employee_no]);
            }
        }, 'e.id', 'source_id');
    }

    private function loanArrears(int $cid, bool $dry, array &$result): void
    {
        $limit = now()->startOfDay()->subMonthsNoOverflow(self::ARREARS_MONTHS)->toDateString();
        $query = DB::table('hra_loan_instalments as i')
            ->join('hra_loans as l', 'l.id', '=', 'i.loan_id')->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->where('i.created_by', $cid)->where('l.created_by', $cid)->where('e.created_by', $cid)
            ->where('i.status', 'scheduled')->where('i.due_month', '<=', $limit)
            ->where(fn ($q) => $q->where('l.status', 'active')->orWhere(fn ($w) => $w->where('l.status', 'settled_early')->where('l.balance', '>', 0)));
        $query = $this->withProfile($query, $cid)
            ->select(['i.id as source_id', 'e.id as employee_id', 'e.employee_id as employee_no', 'l.id as loan_id', 'i.sequence', 'i.due_month', 'i.amount', 'hp.establishment_id', 'sup.user_id as superior_user_id']);

        $query->chunkById(300, function ($rows) use ($cid, $dry, &$result) {
            $this->deliver($cid, 'loan_arrears', 'loan_instalment', 'm' . self::ARREARS_MONTHS, $rows, $dry, $result, [['hr', 'manage-hra-loans']],
                fn ($r) => ['loan_id' => (int) $r->loan_id, 'sequence' => (int) $r->sequence, 'due_month' => substr((string) $r->due_month, 0, 10), 'amount' => round((float) $r->amount, 2), 'employee_no' => $r->employee_no]);
        }, 'i.id', 'source_id');
    }

    // ------------------------------------------------------------------ plumbing

    /** Joins the employee profile (alias hp) and the direct superior's employee row (alias sup, user must be an enabled user of the company). */
    private function withProfile($query, int $cid)
    {
        return $query->leftJoin('hra_employee_profiles as hp', function ($join) use ($cid) {
            $join->on('hp.employee_id', '=', 'e.id')->where('hp.created_by', '=', $cid);
        })->leftJoin('employees as sup', function ($join) use ($cid) {
            $join->on('sup.id', '=', 'hp.superior_employee_id')->where('sup.created_by', '=', $cid);
        });
    }

    /**
     * @param array<int, array{0: string, 1: ?string}> $recipients [recipient type, permission] (superior has no permission)
     */
    private function deliver(int $cid, string $kind, string $sourceType, string $threshold, $rows, bool $dry, array &$result, array $recipients, callable $payload): void
    {
        $existing = HrWorkAlert::forCompany($cid)->where('kind', $kind)->where('source_type', $sourceType)->where('threshold_key', $threshold)
            ->whereIn('source_id', $rows->pluck('source_id')->all())
            ->get(['source_id', 'recipient_type', 'recipient_user_id'])
            ->mapWithKeys(fn ($a) => [$a->source_id . '|' . $a->recipient_type . '|' . $a->recipient_user_id => true]);

        $superiorIds = $rows->pluck('superior_user_id')->filter()->unique()->all();
        $superiors = $superiorIds ? User::where('created_by', $cid)->where('is_disable', 0)->whereIn('id', $superiorIds)->pluck('id')->flip() : collect();

        $now = now();
        $insert = [];
        foreach ($rows as $row) {
            $result['due']++;
            foreach ($recipients as [$type, $permission]) {
                $userIds = $type === 'superior'
                    ? (($row->superior_user_id && isset($superiors[$row->superior_user_id])) ? [(int) $row->superior_user_id] : [])
                    : collect($this->usersWith($cid, $permission))->filter(fn (User $u) => $this->allows($u, $cid, $row->establishment_id))->pluck('id')->map(fn ($i) => (int) $i)->all();
                foreach ($userIds as $userId) {
                    if (isset($existing[$row->source_id . '|' . $type . '|' . $userId])) {
                        $result['skipped']++;
                        continue;
                    }
                    $result['items'][] = ['kind' => $kind, 'source_id' => (int) $row->source_id, 'employee_id' => (int) $row->employee_id, 'recipient_type' => $type, 'user_id' => $userId];
                    $insert[] = [
                        'kind' => $kind, 'employee_id' => $row->employee_id, 'source_type' => $sourceType, 'source_id' => $row->source_id, 'recipient_type' => $type,
                        'recipient_user_id' => $userId, 'threshold_key' => $threshold, 'payload' => json_encode($payload($row)), 'sent_at' => $now, 'read_at' => null,
                        'creator_id' => $cid, 'created_by' => $cid, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
        }
        if ($dry) {
            $result['sent'] += count($insert);

            return;
        }
        $mailKind = ['clearance_overdue' => 'clearance_overdue', 'contract_end' => 'contract_ending', 'probation_end' => 'probation_ending'][$kind] ?? null;
        if ($mailKind && NotificationSettings::kindEnabled($cid, $mailKind)) {
            // E-mail is on for this kind: insert row by row so that only rows that were really new are e-mailed (loan arrears are never e-mailed: amounts).
            foreach ($insert as $row) {
                $done = DB::table('hra_work_alerts')->insertOrIgnore([$row]);
                $result['sent'] += $done;
                $result['skipped'] += 1 - $done;
                if ($done) {
                    $this->email($cid, $mailKind, $row);
                }
            }

            return;
        }
        foreach (array_chunk($insert, 200) as $batch) {
            // insertOrIgnore: another run may have recorded the same alert first; it is counted as skipped, not sent.
            $done = DB::table('hra_work_alerts')->insertOrIgnore($batch);
            $result['sent'] += $done;
            $result['skipped'] += count($batch) - $done;
        }
    }

    /** E-mail copy of a new alert row (never throws). Only the employee, the task title and a date are sent. */
    private function email(int $cid, string $mailKind, array $row): void
    {
        $payload = json_decode((string) $row['payload'], true) ?: [];
        if ($mailKind === 'clearance_overdue') {
            $en = trim('Clearance task ' . ($payload['task_title'] ?? '') . ' was due on ' . ($payload['due_date'] ?? ''));
            $ar = trim('مهمة إخلاء الطرف ' . ($payload['task_title'] ?? '') . ' كان موعدها ' . ($payload['due_date'] ?? ''));
        } elseif ($mailKind === 'probation_ending') {
            $en = 'The probation period ends on ' . ($payload['probation_end_date'] ?? '');
            $ar = 'تنتهي فترة التجربة في ' . ($payload['probation_end_date'] ?? '');
        } else {
            $en = 'The contract ends on ' . ($payload['expiry_date'] ?? '');
            $ar = 'ينتهي العقد في ' . ($payload['expiry_date'] ?? '');
        }
        EmailDelivery::notify($cid, $mailKind, (int) $row['recipient_user_id'], ['employee_id' => $row['employee_id'], 'detail_en' => $en, 'detail_ar' => $ar]);
    }

    /** Enabled users of the company (owner included) that hold the permission; loaded once per company and permission. @return array<int, User> */
    private function usersWith(int $cid, string $permission): array
    {
        $key = $cid . ':' . $permission;

        return $this->usersByPermission[$key] ??= User::where(fn ($q) => $q->where('id', $cid)->orWhere('created_by', $cid))
            ->where('is_disable', 0)->whereNotIn('type', ['client', 'vendor'])->get()
            ->filter(fn (User $u) => $u->can($permission))->values()->all();
    }

    /** Establishment scope of a user, read once. */
    private function allows(User $user, int $cid, ?int $establishmentId): bool
    {
        $key = $user->id;
        if (!array_key_exists($key, $this->scopeByUser)) {
            $this->scopeByUser[$key] = \Workdo\HrAdvanced\Services\EstablishmentScope::allowedIds($user, $cid);
        }
        $ids = $this->scopeByUser[$key];

        return $ids === null || ($establishmentId !== null && in_array((int) $establishmentId, $ids, true));
    }
}
