<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/** The standard reports, by key. A user sees a report only with view-hra-reports AND the report's own data permission. */
class ReportRegistry
{
    /** @return array<string, HrReport> */
    public static function all(): array
    {
        $reports = [
            new HeadcountReport(), new JoinersLeaversReport(), new LeaveTakenReport(), new LoansReport(), new SalaryCostReport(),
            new DocumentRenewalsReport(), new ExitsReport(), new EmployeeLookupReport(),
        ];

        return collect($reports)->keyBy(fn (HrReport $r) => $r->key())->all();
    }

    public static function find(string $key): ?HrReport
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, HrReport> */
    public static function allowedFor(User $user): array
    {
        if (!$user->can('view-hra-reports')) {
            return [];
        }

        return array_filter(self::all(), fn (HrReport $r) => $user->can($r->permission()));
    }
}
