<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\JournalSource;

/**
 * Expense analysis from posted journals (Shakir item 50).
 *
 * Expense = debit less credit on expense accounts. Department is the cost centre: that view is
 * the Profit & Loss by Cost Centre report, so it is not repeated here.
 */
class ExpenseReports
{
    public function __construct(private LedgerHelper $ledger, private PartyNames $parties)
    {
    }

    /** Expenses per supplier, found through the bill or debit note behind each journal. */
    public function bySupplier(array $filters): array
    {
        $expenseIds = $this->expenseAccountIds();
        $journals = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$filters['from_date'], $filters['to_date']])
            ->whereIn('i.account_id', $expenseIds ?: [0])
            ->groupBy('j.id', 'j.entry_type', 'j.reference_type', 'j.reference_id')
            ->selectRaw('j.id, j.entry_type, j.reference_type, j.reference_id, SUM(i.debit_amount) - SUM(i.credit_amount) as amount')
            ->get();

        $vendorOf = $this->vendorsOfJournals($journals);
        $totals = [];
        foreach ($journals as $journal) {
            $vendor = $vendorOf[$journal->id] ?? 0;
            $totals[$vendor] = ($totals[$vendor] ?? 0.0) + (float) $journal->amount;
        }
        $names = $this->parties->vendors(array_filter(array_keys($totals)));

        $grand = array_sum($totals);
        $rows = [];
        foreach ($totals as $vendor => $amount) {
            if (abs($amount) < 0.005) {
                continue;
            }
            $rows[] = [
                'supplier' => $vendor ? ($names[$vendor] ?? __('Unknown')) : __('No supplier (expenses, payroll, manual journals)'),
                'amount' => round($amount, 2),
                'share' => abs($grand) >= 0.005 ? round($amount / $grand * 100, 1) : null,
                '_vendor' => $vendor,
            ];
        }
        usort($rows, fn ($a, $b) => [$a['_vendor'] === 0, -$a['amount']] <=> [$b['_vendor'] === 0, -$b['amount']]);
        $rows = array_map(fn ($row) => array_diff_key($row, ['_vendor' => true]), $rows);
        $rows[] = ['supplier' => __('Total'), 'amount' => round($grand, 2), 'share' => null, '_style' => 'total',
            '_drill' => ['amount' => DrillDown::ledger($expenseIds, $filters['from_date'], $filters['to_date'])]];

        return [
            'columns' => [
                ['key' => 'supplier', 'label' => __('Supplier'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Expense'), 'type' => 'money'],
                ['key' => 'share', 'label' => __('% of Total'), 'type' => 'percent'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Total Expenses'), 'value' => round($grand, 2), 'type' => 'money'],
                ['label' => __('Suppliers'), 'value' => count(array_filter(array_keys($totals))), 'type' => 'number'],
            ],
            'notes' => [
                __('Expense = debits less credits on expense accounts in posted journals, in the company currency.'),
                __('The supplier comes from the bill or debit note behind the journal, including imported Zoho bills. Other journals show under No supplier.'),
                __('For expenses by department, use Profit & Loss by Cost Centre.'),
            ],
        ];
    }

    /** Expense per account for the 12 months ending with the month of the as-of date. */
    public function trend(array $filters): array
    {
        $end = Carbon::parse($filters['as_of_date'])->endOfMonth();
        $start = $end->copy()->startOfMonth()->subMonths(11);
        $months = [];
        for ($month = $start->copy(); $month <= $end; $month->addMonth()) {
            $months['m'.$month->format('Ym')] = $month->copy();
        }

        $expenseIds = $this->expenseAccountIds();
        $lines = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('i.account_id', $expenseIds ?: [0])
            ->groupBy('i.account_id', DB::raw("DATE_FORMAT(j.journal_date, '%Y%m')"))
            ->selectRaw("i.account_id, DATE_FORMAT(j.journal_date, '%Y%m') as ym, SUM(i.debit_amount) - SUM(i.credit_amount) as amount")
            ->get();

        $amounts = [];
        foreach ($lines as $line) {
            $amounts[(int) $line->account_id]['m'.$line->ym] = (float) $line->amount;
        }

        $rows = [];
        $total = array_fill_keys([...array_keys($months), 'total'], 0.0);
        foreach ($this->ledger->accounts() as $id => $account) {
            if (!isset($amounts[$id])) {
                continue;
            }
            $row = ['account' => $account['label']];
            foreach ($months as $key => $month) {
                $value = round($amounts[$id][$key] ?? 0.0, 2);
                $row[$key] = $value;
                $total[$key] += $value;
                if (abs($value) >= 0.005) {
                    $row['_drill'][$key] = DrillDown::ledger([$id], $month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString());
                }
            }
            $row['total'] = round(array_sum(array_intersect_key($row, $months)), 2);
            $total['total'] += $row['total'];
            if (abs($row['total']) < 0.005 && !array_filter(array_intersect_key($row, $months), fn ($v) => abs($v) >= 0.005)) {
                continue;
            }
            $rows[] = $row;
        }
        $rows[] = ['account' => __('Total')] + array_map(fn ($v) => round($v, 2), $total) + ['_style' => 'total'];

        $columns = [['key' => 'account', 'label' => __('Account'), 'type' => 'text']];
        foreach ($months as $key => $month) {
            $columns[] = ['key' => $key, 'label' => $month->format('M Y'), 'type' => 'money'];
        }
        $columns[] = ['key' => 'total', 'label' => __('Total'), 'type' => 'money'];

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('12-Month Expenses'), 'value' => round($total['total'], 2), 'type' => 'money'],
                ['label' => __('Monthly Average'), 'value' => round($total['total'] / 12, 2), 'type' => 'money'],
            ],
            'notes' => [
                __('12 months ending with the month of the date chosen. Expense = debits less credits on expense accounts in posted journals.'),
            ],
        ];
    }

    private function expenseAccountIds(): array
    {
        return $this->ledger->idsWhere(fn ($account) => $account['category'] === 'expenses');
    }

    /** Journal id => vendor user id, for journals that come from a bill or debit note of this company. */
    private function vendorsOfJournals($journals): array
    {
        $billIds = [];
        $noteIds = [];
        $billNumbers = [];
        foreach ($journals as $journal) {
            $reference = trim((string) $journal->reference_type);
            if (JournalSource::type($journal->entry_type, $reference) === 'imported') {
                if (JournalSource::source($journal->entry_type, $reference) === 'Zoho Bill') {
                    $number = trim(substr($reference, strlen('Zoho Bill')));
                    if ($number !== '') {
                        $billNumbers[$journal->id] = $number;
                    }
                }
                continue;
            }
            $base = preg_replace('/_reversal$/', '', $reference);
            if ($base === 'purchase_invoice' && $journal->reference_id) {
                $billIds[$journal->id] = (int) $journal->reference_id;
            } elseif ($base === 'debit_note' && $journal->reference_id) {
                $noteIds[$journal->id] = (int) $journal->reference_id;
            }
        }

        $result = [];
        $map = fn (string $table, array $ids, string $by) => $ids
            ? DB::table($table)->where('created_by', creatorId())->whereIn($by, array_values($ids))->pluck('vendor_id', $by)->all()
            : [];
        $bills = $map('purchase_invoices', $billIds, 'id');
        $notes = $map('debit_notes', $noteIds, 'id');
        $byNumber = $map('purchase_invoices', $billNumbers, 'invoice_number');
        foreach ($billIds as $journal => $id) {
            $result[$journal] = (int) ($bills[$id] ?? 0);
        }
        foreach ($noteIds as $journal => $id) {
            $result[$journal] = (int) ($notes[$id] ?? 0);
        }
        foreach ($billNumbers as $journal => $number) {
            $result[$journal] = (int) ($byNumber[$number] ?? 0);
        }

        return $result;
    }
}
