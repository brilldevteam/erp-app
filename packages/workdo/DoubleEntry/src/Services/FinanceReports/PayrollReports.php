<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\DoubleEntry\Services\GratuityPreview;

/**
 * Payroll cost by department (Shakir item 52, department subtotals).
 *
 * Read only. Pension, gratuity accruals and the WPS file are separate packages (finance phase 2, D5).
 */
class PayrollReports
{
    /** Payroll runs that count as payroll cost. Drafts and cancelled runs are left out. */
    private const COUNTED_STATUSES = ['processing', 'completed'];

    public function costByDepartment(array $filters): array
    {
        $columns = [
            ['key' => 'name', 'label' => __('Department / Employee'), 'type' => 'text'],
            ['key' => 'payslips', 'label' => __('Payslips'), 'type' => 'number'],
            ['key' => 'basic', 'label' => __('Basic Salary'), 'type' => 'money'],
            ['key' => 'allowances', 'label' => __('Allowances'), 'type' => 'money'],
            ['key' => 'gross', 'label' => __('Gross Pay'), 'type' => 'money'],
            ['key' => 'deductions', 'label' => __('Deductions'), 'type' => 'money'],
            ['key' => 'net', 'label' => __('Net Pay'), 'type' => 'money'],
        ];
        if (!Schema::hasTable('payroll_entries')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Payroll is not set up.')]];
        }
        $user = Auth::user();
        $access = $user->can('manage-payrolls') ? GratuityPreview::employeeAccess() : null;
        if ($access === null) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Payroll figures are not shown: you need the right to see payrolls and to see employees.')]];
        }
        $own = $access === 'own';
        $company = creatorId();

        $entries = DB::table('payroll_entries as pe')
            ->join('payrolls as p', 'p.id', '=', 'pe.payroll_id')
            ->leftJoin('employees as e', function ($join) {
                $join->on('e.user_id', '=', 'pe.employee_id')->on('e.created_by', '=', 'pe.created_by');
            })
            ->leftJoin('users as u', 'u.id', '=', 'pe.employee_id')
            ->leftJoin('departments as d', function ($join) {
                $join->on('d.id', '=', 'e.department_id')->on('d.created_by', '=', 'pe.created_by');
            })
            ->where('pe.created_by', $company)->where('p.created_by', $company)
            ->whereIn('p.status', self::COUNTED_STATUSES)
            ->whereBetween('p.pay_period_end', [$filters['from_date'], $filters['to_date']])
            ->when($own, fn ($q) => $q->where(fn ($w) => $w->where('e.creator_id', $user->id)->orWhere('e.user_id', $user->id)))
            ->groupBy('d.id', 'd.department_name', 'pe.employee_id', 'u.name')
            ->orderBy('d.department_name')->orderBy('u.name')
            ->selectRaw('d.id as department_id, d.department_name, pe.employee_id, u.name, COUNT(*) as payslips,
                SUM(pe.basic_salary) as basic, SUM(pe.total_allowances) as allowances, SUM(pe.gross_pay) as gross,
                SUM(pe.total_deductions) as deductions, SUM(pe.net_pay) as net')
            ->get();

        $keys = ['payslips', 'basic', 'allowances', 'gross', 'deductions', 'net'];
        $rows = [];
        $grand = array_fill_keys($keys, 0.0);
        foreach ($entries->groupBy(fn ($e) => (int) ($e->department_id ?? 0)) as $departmentId => $people) {
            $name = $departmentId ? (string) $people->first()->department_name : __('No department');
            $rows[] = ['name' => $name, '_style' => 'section'];
            $subtotal = array_fill_keys($keys, 0.0);
            foreach ($people as $person) {
                $row = ['name' => $person->name ?: __('Unknown'), 'level' => 1];
                foreach ($keys as $key) {
                    $row[$key] = $key === 'payslips' ? (int) $person->payslips : round((float) $person->{$key}, 2);
                    $subtotal[$key] += $row[$key];
                }
                $rows[] = $row;
            }
            $rows[] = ['name' => $name.' '.__('Subtotal')] + array_map(fn ($v) => round($v, 2), $subtotal) + ['_style' => 'subtotal'];
            foreach ($keys as $key) {
                $grand[$key] += $subtotal[$key];
            }
        }
        $rows[] = ['name' => __('Total')] + array_map(fn ($v) => round($v, 2), $grand) + ['_style' => 'total'];

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Gross Pay'), 'value' => round($grand['gross'], 2), 'type' => 'money'],
                ['label' => __('Net Pay'), 'value' => round($grand['net'], 2), 'type' => 'money'],
                ['label' => __('Employees'), 'value' => $entries->pluck('employee_id')->unique()->count(), 'type' => 'number'],
            ],
            'notes' => array_values(array_filter([
                __('Payroll runs in processing or completed status whose pay period ends in the chosen dates. Drafts and cancelled runs are left out.'),
                __('The department is the employee\'s current department.'),
                $own ? __('Only employees you may see are shown, so totals cover those employees only.') : null,
                __('Employer pension and gratuity accruals are not included yet.'),
            ])),
        ];
    }
}
