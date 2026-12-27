<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): scheduled report emails. The preview sends nothing; the command
 * finance:send-report-schedules (finance phase 2, item 65; cron every 5 minutes) sends due reports directly
 * through ScheduledReportSender, but only while this company's switch is on AND the finance email server lock
 * (FINANCE_EMAIL_DELIVERY) is open. No queue worker is needed.
 * deliverable() is the check the sender uses: it reads each recipient again at that moment
 * (still a user of the company, still active, still allowed to see finance reports), so a saved
 * schedule never outlives a later revoke.
 */
class ReportSchedules
{
    public const ENABLED = 'report_schedules_enabled';

    /** Sending is built (finance phase 2, item 65); it still runs only behind enabled(). */
    public const DELIVERY_BUILT = true;

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::emailOn(self::ENABLED, $company ?? creatorId());
    }

    /**
     * Reports that may not be emailed on a schedule: provisional previews, group reports across companies, payroll
     * and user access. Finance reports have no rights of their own beyond manage-double-entry-reports, so the
     * approved list is every other report.
     */
    public const NOT_SCHEDULABLE = [
        'gratuity-preview', 'pension-preview', 'wps-reconciliation', 'loan-schedule-preview', 'cwip-preview', 'credit-limit-preview',
        'period-schedules', 'cash-flow-forecast', 'close-checklist', 'group-report-preview', 'translated-trial-balance',
        'consolidated-financial-position', 'consolidated-income-statement', 'intercompany-balances', 'ifrs-statements-preview',
        'audit-lead-sheets', 'grni-reconciliation', 'three-way-match-exceptions', 'ecl-provision-preview', 'fx-revaluation-preview',
        'inventory-costing-diagnostics', 'stock-grni-gl-reconciliation', 'payroll-cost-by-department', 'user-access',
    ];

    public static function schedulable(string $report): bool
    {
        return FinanceReportRegistry::exists($report) && !in_array($report, self::NOT_SCHEDULABLE, true);
    }

    /** Users of the company who may be chosen: the company and its staff, active, not clients or vendors. */
    public function users(int $company): array
    {
        return User::where(fn ($q) => $q->where('id', $company)->orWhere('created_by', $company))
            ->whereNotIn('type', ['client', 'vendor', 'customer'])
            ->where(fn ($q) => $q->whereNull('is_disable')->orWhere('is_disable', 0))
            ->orderBy('name')->get(['id', 'name', 'email'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->all();
    }

    /** The report filters for a run on $runDate. */
    public function filters(ReportSchedule $schedule, string $runDate): array
    {
        $run = CarbonImmutable::parse($runDate);
        [$from, $to] = match ($schedule->period) {
            'previous_month' => [$run->subMonthNoOverflow()->startOfMonth(), $run->subMonthNoOverflow()->endOfMonth()],
            'month_to_date' => [$run->startOfMonth(), $run],
            'previous_week' => [$run->startOfWeek()->subWeek(), $run->startOfWeek()->subDay()],
            'year_to_date' => [$run->startOfYear(), $run],
            default => [$run, $run],
        };
        $type = FinanceReportRegistry::definitions()[$schedule->report]['filters'] ?? 'none';

        return FinanceReportRegistry::filters($schedule->report, match ($type) {
            'period' => ['from_date' => $from->toDateString(), 'to_date' => $to->toDateString()],
            'as_of' => ['as_of_date' => $to->toDateString()],
            default => [],
        });
    }

    /** The next date the schedule would be due on or after $from. Informational only: nothing is scheduled. */
    public function nextDue(ReportSchedule $schedule, string $from): string
    {
        $date = CarbonImmutable::parse($from);
        for ($i = 0; $i < 40; $i++, $date = $date->addDay()) {
            if ($schedule->frequency === 'daily'
                || ($schedule->frequency === 'weekly' && $date->dayOfWeekIso === ($schedule->run_day ?: 1))
                || ($schedule->frequency === 'monthly' && $date->day === ($schedule->run_day ?: 1))) {
                return $date->toDateString();
            }
        }

        return $date->toDateString();
    }

    /** Why a recipient would not get the report now; empty when the recipient is allowed. Read again every time. */
    public function refusals(ReportSchedule $schedule, int $userId): array
    {
        $company = (int) $schedule->created_by;
        $user = User::find($userId);
        if (!$user) {
            return [__('The user no longer exists.')];
        }
        $reasons = [];
        if ((int) $user->id !== $company && (int) $user->created_by !== $company) {
            $reasons[] = __('The user is not part of this company.');
        }
        if (in_array($user->type, ['client', 'vendor', 'customer'], true)) {
            $reasons[] = __('Clients and vendors cannot receive internal reports.');
        }
        if ((int) ($user->is_disable ?? 0) === 1 || ((int) $user->id !== $company && (int) ($user->is_enable_login ?? 1) === 0)) {
            $reasons[] = __('The user is disabled or cannot log in.');
        }
        if (!$user->can('manage-double-entry-reports')) {
            $reasons[] = __('The user no longer has the right to see finance reports.');
        }
        if (!FinanceReportRegistry::exists($schedule->report)) {
            $reasons[] = __('The report no longer exists.');
        }

        return $reasons;
    }

    /** The recipients a sender could use at this moment. Every check is made again here. */
    public function deliverable(ReportSchedule $schedule): array
    {
        if (!$schedule->is_active || !self::enabled((int) $schedule->created_by)) {
            return [];
        }

        return array_values(array_filter((array) $schedule->recipient_ids, fn ($id) => $this->refusals($schedule, (int) $id) === []));
    }

    /**
     * What would be sent on $runDate, per recipient: the report is built as that recipient, so the rows are only those
     * the recipient may see. Nothing is sent, queued or stored.
     */
    public function preview(ReportSchedule $schedule, string $runDate): array
    {
        $filters = $this->filters($schedule, $runDate);
        $allowed = $this->deliverable($schedule);
        $definition = FinanceReportRegistry::definitions()[$schedule->report] ?? null;
        $current = Auth::user();
        $out = [];
        foreach ((array) $schedule->recipient_ids as $id) {
            $id = (int) $id;
            $user = User::find($id);
            $reasons = $this->refusals($schedule, $id);
            if (!$schedule->is_active) {
                $reasons[] = __('The schedule is switched off.');
            }
            $entry = ['user_id' => $id, 'name' => $user?->name ?? '#'.$id, 'email' => $user?->email, 'would_receive' => in_array($id, $allowed, true) && $reasons === [], 'reasons' => $reasons];
            if ($entry['would_receive'] && $definition) {
                $entry += [
                    'subject' => $definition['title'].' - '.FinanceReportRegistry::periodLabel($filters),
                    'file' => $schedule->report.'-'.$runDate.'.xlsx',
                ];
                // Figures are shown only to a viewer who may read reports and who is either this recipient or
                // the company owner. Otherwise the preview would show report figures built with another
                // user's rights to someone who may not see them.
                $mayView = $current && $current->can('manage-double-entry-reports')
                    && ($id === (int) $current->id || (int) $current->id === (int) $schedule->created_by);
                if (!$mayView) {
                    $entry['figures_hidden'] = __('Figures are shown only for your own copy.');
                    $out[] = $entry;
                    continue;
                }
                try {
                    Auth::setUser($user);
                    $report = FinanceReportRegistry::run($schedule->report, $filters);
                } finally {
                    Auth::setUser($current);
                }
                $entry += [
                    'rows' => count($report['rows']),
                    'summary' => array_map(fn ($s) => ['label' => $s['label'], 'value' => $s['value']], array_slice($report['summary'], 0, 6)),
                    'notes' => array_slice($report['notes'], 0, 1),
                ];
            }
            $out[] = $entry;
        }

        return ['run_date' => $runDate, 'period' => FinanceReportRegistry::periodLabel($filters), 'title' => $definition['title'] ?? $schedule->report, 'recipients' => $out, 'sent' => false];
    }
}
