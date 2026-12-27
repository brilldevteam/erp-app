<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/** Shared query helpers of the standard reports: tenant + establishment scope, the five employee filters, month grouping, masking. */
abstract class AbstractReport implements HrReport
{
    public function permission(): string
    {
        return 'view-hra-reports';
    }

    public function filters(): array
    {
        return [...ReportFilters::EMPLOYEE, 'date_from', 'date_to'];
    }

    public function defaultRange(): ?array
    {
        return ['from' => now()->startOfYear()->toDateString(), 'to' => now()->toDateString()];
    }

    /**
     * Employees of this company the user may reach, joined with their HR profile (alias hp) and narrowed by the employee filters.
     * Alias e = employees. Every report starts from this so scope and filters can never be forgotten.
     */
    protected function employees(int $cid, User $user, array $f): Builder
    {
        $query = DB::table('employees as e')
            ->leftJoin('hra_employee_profiles as hp', function ($join) use ($cid) {
                $join->on('hp.employee_id', '=', 'e.id')->where('hp.created_by', '=', $cid);
            })
            ->where('e.created_by', $cid);
        EstablishmentScope::applyToEmployees($query, $user, $cid, 'e');

        return $this->narrow($query, $f);
    }

    /** The five employee filters on a query that has the aliases e and hp. */
    protected function narrow(Builder $query, array $f): Builder
    {
        foreach (['establishment_id', 'work_location_id', 'nationality_id', 'grade_id'] as $key) {
            if (!empty($f[$key])) {
                $query->where('hp.' . $key, $f[$key]);
            }
        }
        if (!empty($f['department_id'])) {
            $query->where('e.department_id', $f['department_id']);
        }

        return $query;
    }

    /** SQL that turns a date column into 'Y-m'. */
    protected function month(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', {$column})" : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    protected function canSeeMoney(User $user): bool
    {
        return SensitiveDataMasker::canView($user);
    }

    /** Money cell as the user may see it. */
    protected function money(mixed $value, bool $visible): mixed
    {
        return $visible ? round((float) $value, 2) : SensitiveDataMasker::mask(round((float) $value, 2));
    }

    protected function dash(?string $en, ?string $fallback = null): string
    {
        return $en !== null && $en !== '' ? $en : ($fallback ?? __('Unassigned'));
    }

    protected function endOfDay(string $date): string
    {
        return Carbon::parse($date)->endOfDay()->toDateTimeString();
    }

    protected function startOfDay(string $date): string
    {
        return Carbon::parse($date)->startOfDay()->toDateTimeString();
    }

    /** Leave kind code -> label (static strings so they can be translated). */
    protected function kindLabel(string $kind): string
    {
        return [
            'annual' => __('Annual'), 'business' => __('Business'), 'emergency' => __('Emergency'), 'unpaid' => __('Unpaid'), 'local' => __('Local'),
            'sick' => __('Sick'), 'undertime' => __('Undertime'), 'maternity' => __('Maternity'), 'hajj' => __('Hajj'), 'omrah' => __('Omrah'),
        ][$kind] ?? $kind;
    }

    protected function exitTypeLabel(string $type): string
    {
        return [
            'resignation' => __('Resignation'), 'termination' => __('Termination'), 'illness' => __('Illness'), 'contract_end_1y' => __('Contract end (1 year)'),
            'contract_end_2y' => __('Contract end (2 years)'), 'absconded' => __('Absconded'), 'death' => __('Death'),
        ][$type] ?? $type;
    }

    /** @return array{type: string, series: array} */
    protected function chart(string $type, array $series): array
    {
        return ['type' => $type, 'series' => $series];
    }

    /** @param array<int, array{label: string, value: int|float}> $points */
    protected function series(string $name, array $points): array
    {
        return ['name' => $name, 'points' => array_values($points)];
    }
}
