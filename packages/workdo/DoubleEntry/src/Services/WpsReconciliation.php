<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Shakir Step 5 stage S7 (PROVISIONAL): read-only payroll-to-bank (WPS) reconciliation preview.
 *
 * For the payrolls with a pay date in the period it compares each payroll line's net pay with the bank
 * payment the ERP recorded when the salary was paid (bank transaction "PAYROLL-<line id>") and the salary
 * journal, and checks the payroll header total against its lines. It lists employees with a missing QID or
 * missing bank details, and employees in service with no payroll line. It shows only whether a QID or bank
 * detail is on file, never the number itself.
 *
 * Nothing is changed: no WPS (SIF) file is made, payroll is not changed and no payment is posted. The bank
 * file format and the matching rules wait for validation.
 */
class WpsReconciliation
{
    public const ENABLED = 'wps_preview_enabled';

    /** Bank fields that must be on file for a salary transfer (field => label). */
    private const BANK_FIELDS = ['bank_name' => 'bank name', 'account_holder_name' => 'account holder', 'account_number' => 'account number', 'bank_identifier_code' => 'bank code'];

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** Finance report "Payroll to Bank (WPS) Reconciliation (Provisional)". */
    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'payroll', 'label' => __('Payroll'), 'type' => 'text'],
            ['key' => 'employee', 'label' => __('Employee'), 'type' => 'text'],
            ['key' => 'qid', 'label' => __('QID'), 'type' => 'text'],
            ['key' => 'bank', 'label' => __('Bank details'), 'type' => 'text'],
            ['key' => 'net', 'label' => __('Net pay'), 'type' => 'money'],
            ['key' => 'paid', 'label' => __('Paid per bank records'), 'type' => 'money'],
            ['key' => 'difference', 'label' => __('Difference'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The WPS reconciliation preview is switched off for this company. A user with the right to manage it can switch it on on the WPS page.')]];
        }
        $user = Auth::user();
        $access = $user->can('manage-wps-preview') && $user->can('manage-payrolls') ? GratuityPreview::employeeAccess() : null;
        if ($access === null) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Payroll lines are not shown: you need the right to manage the WPS preview, to see payrolls, and to see employees.')]];
        }

        $from = CarbonImmutable::parse($filters['from_date'])->startOfDay();
        $to = CarbonImmutable::parse($filters['to_date'])->startOfDay();
        $own = $access === 'own';

        // Employees the user may see. Only "on file" flags leave this query: QID and bank numbers are not selected.
        $employees = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.created_by', $company)
            ->when($own, fn ($q) => $q->where(fn ($w) => $w->where('e.creator_id', $user->id)->orWhere('e.user_id', $user->id)))
            ->get([
                'e.id', 'e.employee_id', 'e.user_id', 'e.date_of_joining', 'u.name',
                DB::raw("(e.qid_number IS NOT NULL AND TRIM(e.qid_number) <> '') as has_qid"),
                ...array_map(fn ($f) => DB::raw("(e.$f IS NOT NULL AND TRIM(e.$f) <> '') as has_$f"), array_keys(self::BANK_FIELDS)),
            ])->keyBy('user_id');

        $payrolls = DB::table('payrolls')->where('created_by', $company)->whereBetween('pay_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('pay_date')->orderBy('id')->get(['id', 'title', 'pay_date', 'status', 'is_payroll_paid', 'total_net_pay', 'bank_account_id']);
        $lines = DB::table('payroll_entries')->where('created_by', $company)->whereIn('payroll_id', $payrolls->pluck('id'))
            ->orderBy('id')->get(['id', 'payroll_id', 'employee_id', 'net_pay', 'status'])->groupBy('payroll_id');
        $lineIds = $lines->flatten()->pluck('id');
        $bank = DB::table('bank_transactions')->where('created_by', $company)
            ->whereIn('reference_number', $lineIds->map(fn ($id) => 'PAYROLL-'.$id)->all())
            ->where('transaction_status', '<>', 'cancelled')
            ->get(['reference_number', 'amount'])->groupBy('reference_number');
        $journals = DB::table('journal_entries')->where('created_by', $company)->where('reference_type', 'payroll')
            ->whereIn('reference_id', $lineIds)->where('status', 'posted')->pluck('reference_id')->flip();
        $link = Route::has('hrm.employees.edit') && $user->can('edit-employees');
        $payrollLink = Route::has('hrm.payrolls.show');

        $rows = [];
        $totals = ['lines' => 0, 'net' => 0.0, 'header' => 0.0, 'paid_net' => 0.0, 'bank' => 0.0, 'matched' => 0, 'unmatched' => 0, 'unpaid' => 0, 'headers' => 0];
        $seen = [];
        foreach ($payrolls as $p) {
            $cancelled = $p->status === 'cancelled';
            $payrollLines = ($lines[$p->id] ?? collect())->filter(fn ($l) => !$own || isset($employees[$l->employee_id]));
            $rows[] = ['payroll' => $p->title.' ('.$p->pay_date.')', '_style' => 'section'];
            if (!$own) {
                // The header total is shown only to users who may see every employee, since it adds up everyone's pay.
                $lineNet = round((float) ($lines[$p->id] ?? collect())->sum('net_pay'), 2);
                $header = round((float) $p->total_net_pay, 2);
                $problems = [];
                if ($cancelled) {
                    $problems[] = __('Cancelled: not counted');
                }
                if (round($header - $lineNet, 2) != 0.0) {
                    $problems[] = __('Payroll total :header differs from its lines :lines', ['header' => number_format($header, 2), 'lines' => number_format($lineNet, 2)]);
                }
                if ($p->is_payroll_paid === 'paid' && ($lines[$p->id] ?? collect())->isEmpty()) {
                    $problems[] = __('Marked paid but has no payroll lines');
                }
                if (!$p->bank_account_id && !$cancelled) {
                    $problems[] = __('No bank account chosen on the payroll');
                }
                if (!$cancelled) {
                    $totals['header'] += $header;
                    if ($problems) {
                        $totals['headers']++;
                    }
                }
                $rows[] = [
                    'payroll' => __('Payroll total (:status, :paid)', ['status' => __(ucfirst((string) $p->status)), 'paid' => $p->is_payroll_paid === 'paid' ? __('paid') : __('not paid')]),
                    'net' => $header, 'difference' => round($header - $lineNet, 2),
                    'status' => implode('; ', $problems), '_style' => $problems && !$cancelled ? 'warning' : null,
                    '_link' => $payrollLink ? ['payroll' => route('hrm.payrolls.show', $p->id)] : [],
                ];
            }
            foreach ($payrollLines as $l) {
                $e = $employees[$l->employee_id] ?? null;
                $seen[$l->employee_id] = true;
                $net = round((float) $l->net_pay, 2);
                $records = $bank['PAYROLL-'.$l->id] ?? collect();
                $paid = round((float) $records->sum('amount'), 2);
                $status = $this->lineStatus($l->status === 'paid', $records->count(), $net, $paid, isset($journals[$l->id]));
                $row = [
                    'payroll' => '',
                    'employee' => $e ? trim(($e->name ?? '').' '.($e->employee_id ? '('.$e->employee_id.')' : '')) : __('Not an employee of this company'),
                    'qid' => $e ? ($e->has_qid ? __('On file') : __('Missing')) : '',
                    'bank' => $e ? $this->bankText($e) : '',
                    'net' => $net,
                    'paid' => $records->isEmpty() ? null : $paid,
                    'difference' => $records->isEmpty() ? null : round($net - $paid, 2),
                    'status' => $status[1],
                    '_link' => $e && $link ? ['employee' => route('hrm.employees.edit', $e->id)] : [],
                ];
                if (!$e || $status[0] === 'unmatched' || !$e->has_qid || $this->bankText($e) !== __('Complete')) {
                    $row['_style'] = 'warning';
                }
                $rows[] = $row;
                if ($cancelled) {
                    continue;
                }
                $totals['lines']++;
                $totals['net'] += $net;
                $totals['bank'] += $paid;
                if ($l->status === 'paid') {
                    $totals['paid_net'] += $net;
                }
                $totals[$status[0]]++;
            }
        }

        // Employees in service during the period with no payroll line.
        $leaving = $this->leavingDates($company, $employees->keys()->all());
        $missingLine = $employees->filter(function ($e) use ($seen, $to, $from, $leaving) {
            if (isset($seen[$e->user_id]) || !$e->date_of_joining || CarbonImmutable::parse($e->date_of_joining) > $to) {
                return false;
            }
            $left = $leaving[$e->user_id] ?? null;

            return !$left || CarbonImmutable::parse($left) >= $from;
        })->sortBy('name');
        if ($missingLine->isNotEmpty()) {
            $rows[] = ['payroll' => __('Employees in service with no payroll line in the period'), '_style' => 'section'];
            foreach ($missingLine as $e) {
                $rows[] = [
                    'employee' => trim(($e->name ?? '').' '.($e->employee_id ? '('.$e->employee_id.')' : '')),
                    'qid' => $e->has_qid ? __('On file') : __('Missing'), 'bank' => $this->bankText($e),
                    'status' => __('No payroll line'), '_style' => 'warning',
                    '_link' => $link ? ['employee' => route('hrm.employees.edit', $e->id)] : [],
                ];
            }
        }
        $inScope = $employees->filter(fn ($e) => isset($seen[$e->user_id]) || $missingLine->has($e->user_id));
        $missingQid = $inScope->filter(fn ($e) => !$e->has_qid)->count();
        $missingBank = $inScope->filter(fn ($e) => $this->bankText($e) !== __('Complete'))->count();
        $rows[] = ['payroll' => __('Total'), 'net' => round($totals['net'], 2), 'paid' => round($totals['bank'], 2), 'difference' => round($totals['paid_net'] - $totals['bank'], 2), '_style' => 'subtotal'];

        $notes = [
            __('Provisional (Shakir Step 5): a read-only check. No WPS (SIF) file is made, payroll is not changed and no payment is posted. The bank file format and the matching rules are waiting for validation.'),
            __('A payroll line matches when it is paid, has exactly one bank payment record (reference PAYROLL-<line number>) for its net pay, and has a posted salary journal. Cancelled payrolls are listed but not counted. The total difference compares the net pay of paid lines with the bank payment records.'),
            __('QID and bank details show only whether they are on file; the numbers are never shown or exported.'),
        ];
        if ($own) {
            $notes[] = __('Only the employees you may see are listed; payroll totals are hidden because they include other employees.');
        }

        $summary = [
            ['label' => __('Payrolls in the period'), 'value' => $payrolls->count(), 'type' => 'number'],
            ['label' => __('Payroll lines'), 'value' => $totals['lines'], 'type' => 'number'],
            ['label' => __('Net pay on payroll lines'), 'value' => round($totals['net'], 2), 'type' => 'money'],
        ];
        if (!$own) {
            $summary[] = ['label' => __('Net pay on payroll totals'), 'value' => round($totals['header'], 2), 'type' => 'money', 'warning' => round($totals['header'] - $totals['net'], 2) != 0.0];
            $summary[] = ['label' => __('Payrolls that need a look'), 'value' => $totals['headers'], 'type' => 'number', 'warning' => $totals['headers'] > 0];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => array_merge($summary, [
                ['label' => __('Paid per bank records'), 'value' => round($totals['bank'], 2), 'type' => 'money'],
                ['label' => __('Difference: paid lines less bank records'), 'value' => round($totals['paid_net'] - $totals['bank'], 2), 'type' => 'money', 'warning' => round($totals['paid_net'] - $totals['bank'], 2) != 0.0],
                ['label' => __('Lines matched'), 'value' => $totals['matched'], 'type' => 'number'],
                ['label' => __('Lines not matched'), 'value' => $totals['unmatched'], 'type' => 'number', 'warning' => $totals['unmatched'] > 0],
                ['label' => __('Lines not paid yet'), 'value' => $totals['unpaid'], 'type' => 'number'],
                ['label' => __('Employees with no payroll line'), 'value' => $missingLine->count(), 'type' => 'number', 'warning' => $missingLine->isNotEmpty()],
                ['label' => __('Employees missing a QID'), 'value' => $missingQid, 'type' => 'number', 'warning' => $missingQid > 0],
                ['label' => __('Employees missing bank details'), 'value' => $missingBank, 'type' => 'number', 'warning' => $missingBank > 0],
            ]),
            'notes' => $notes,
        ];
    }

    /** @return array{0:string,1:string} [matched|unmatched|unpaid, text] */
    private function lineStatus(bool $paid, int $records, float $net, float $amount, bool $journal): array
    {
        if (!$paid) {
            return $records ? ['unmatched', __('Bank payment recorded but the line is not paid')] : ['unpaid', __('Not paid yet')];
        }
        $problems = [];
        if ($records === 0) {
            $problems[] = __('Marked paid, no bank payment record');
        } elseif ($records > 1) {
            $problems[] = __('More than one bank payment record');
        } elseif (round($net - $amount, 2) != 0.0) {
            $problems[] = __('Bank payment differs from net pay');
        }
        if (!$journal) {
            $problems[] = __('No posted salary journal');
        }

        return $problems ? ['unmatched', implode('; ', $problems)] : ['matched', __('Matched')];
    }

    private function bankText(object $e): string
    {
        $missing = array_values(array_filter(self::BANK_FIELDS, fn ($label, $field) => !$e->{'has_'.$field}, ARRAY_FILTER_USE_BOTH));

        return $missing ? __('Missing').': '.implode(', ', array_map(fn ($m) => __($m), $missing)) : __('Complete');
    }

    /** Earliest approved termination or accepted resignation per user id. */
    private function leavingDates(int $company, array $userIds): array
    {
        $dates = [];
        foreach (DB::table('terminations')->where('created_by', $company)->where('status', 'approved')->whereIn('employee_id', $userIds)->whereNotNull('termination_date')->get(['employee_id', 'termination_date']) as $t) {
            $dates[$t->employee_id][] = substr((string) $t->termination_date, 0, 10);
        }
        foreach (DB::table('resignations')->where('created_by', $company)->where('status', 'accepted')->whereIn('employee_id', $userIds)->get(['employee_id', 'last_working_date']) as $r) {
            $dates[$r->employee_id][] = substr((string) $r->last_working_date, 0, 10);
        }

        return array_map(fn ($d) => min($d), $dates);
    }
}
