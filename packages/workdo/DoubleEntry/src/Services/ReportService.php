<?php

namespace Workdo\DoubleEntry\Services;

use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\OpeningBalance;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\FinanceReports\PartyNames;
use Workdo\DoubleEntry\Services\FinanceReports\SourceDocuments;

class ReportService
{
    public function __construct(private readonly PartyNames $parties, private readonly SourceDocuments $documents)
    {
    }

    public function getGeneralLedger($filters = [])
    {
        $costCentre = \Workdo\Account\Services\CostCentres::filter($filters['cost_centre'] ?? null);
        $accountId = $filters['account_id'] ?? null;
        $fromDate = $filters['from_date'] ?? null;
        $toDate = $filters['to_date'] ?? null;

        $query = JournalEntryItem::select(
                'journal_entry_items.id',
                'journal_entry_items.journal_entry_id',
                'journal_entries.journal_date',
                'journal_entries.journal_number',
                'journal_entries.reference_type',
                'journal_entries.reference_id',
                'journal_entry_items.description',
                'journal_entry_items.debit_amount',
                'journal_entry_items.credit_amount',
                'journal_entry_items.cost_centre_id',
                'chart_of_accounts.account_code',
                'chart_of_accounts.account_name'
            )
            ->join('journal_entries', 'journal_entry_items.journal_entry_id', '=', 'journal_entries.id')
            ->join('chart_of_accounts', 'journal_entry_items.account_id', '=', 'chart_of_accounts.id')
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.created_by', creatorId())
            ->when($accountId, fn($q) => $q->where('journal_entry_items.account_id', $accountId))
            ->when($fromDate, fn($q) => $q->where('journal_entries.journal_date', '>=', $fromDate))
            ->when($toDate, fn($q) => $q->where('journal_entries.journal_date', '<=', $toDate))
            ->orderBy('journal_entries.journal_date', 'asc')
            ->orderBy('journal_entry_items.id', 'asc');

        if ($costCentre) {
            $costCentre->apply($query);
        }

        $entries = $query->get();

        $openingBalance = 0;
        if ($accountId && $fromDate) {
            $openingBalance = $this->getOpeningBalance($accountId, $fromDate, $costCentre);
        }

        $runningBalance = $openingBalance;
        $centres = \Workdo\Account\Models\CostCentre::forCompany()->whereIn('id', $entries->pluck('cost_centre_id')->filter()->unique())->get()->keyBy('id');
        $transactions = $entries->map(function ($entry) use (&$runningBalance, $centres) {
            $runningBalance = round($runningBalance + $entry->debit_amount - $entry->credit_amount, 2);
            return [
                'id' => $entry->id,
                'journal_id' => $entry->journal_entry_id,
                'date' => $entry->journal_date,
                'journal_number' => $entry->journal_number,
                'account_code' => $entry->account_code,
                'account_name' => $entry->account_name,
                'description' => $entry->description,
                'reference_type' => $entry->reference_type,
                'reference_id' => $entry->reference_id,
                'debit' => $entry->debit_amount,
                'credit' => $entry->credit_amount,
                'balance' => $runningBalance,
                'cost_centre' => $entry->cost_centre_id && isset($centres[$entry->cost_centre_id])
                    ? $centres[$entry->cost_centre_id]->code.' - '.$centres[$entry->cost_centre_id]->name
                    : __('Not assigned'),
            ];
        });

        return [
            'opening_balance' => $openingBalance,
            'transactions' => $transactions,
            'closing_balance' => $runningBalance,
        ];
    }

    public function getOpeningBalance($accountId, $date, ?\Workdo\Account\Services\CostCentreFilter $costCentre = null)
    {
        $account = ChartOfAccount::where('created_by', creatorId())->findOrFail($accountId);
        $snapshots = OpeningBalance::where('account_id', $accountId)->where('created_by', creatorId());
        $openingBalance = (clone $snapshots)->where('effective_date', '<=', $date)
            ->orderByDesc('effective_date')->orderByDesc('id')->first();
        // A dated snapshot replaces the master opening amount; never add both.
        $balance = $costCentre ? 0.0 : ($openingBalance
            ? (float)$openingBalance->opening_balance * ($openingBalance->balance_type === 'credit' ? -1 : 1)
            : ($snapshots->exists() ? 0 : (float)$account->opening_balance * ($account->normal_balance === 'credit' ? -1 : 1)));

        $priorTransactions = JournalEntryItem::join('journal_entries', 'journal_entry_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entry_items.account_id', $accountId)
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.created_by', creatorId())
            ->where('journal_entries.journal_date', '<', $date)
            ->when($openingBalance && !$costCentre, fn($query) => $query->where('journal_entries.journal_date', '>=', $openingBalance->effective_date->format('Y-m-d')));
        if ($costCentre) {
            $costCentre->apply($priorTransactions);
        }
        $priorTransactions = $priorTransactions->select(
                DB::raw('SUM(journal_entry_items.debit_amount) as total_debit'),
                DB::raw('SUM(journal_entry_items.credit_amount) as total_credit')
            )
            ->first();

        if ($priorTransactions) {
            $balance += ($priorTransactions->total_debit ?? 0) - ($priorTransactions->total_credit ?? 0);
        }

        return $balance;
    }

    public function getJournalEntries($filters = [])
    {
        $type = $filters['type'] ?? null;
        $source = $filters['source'] ?? null;
        $entries = JournalEntry::where('created_by', creatorId())
            ->when($filters['from_date'] ?? null, fn($q, $date) => $q->where('journal_date', '>=', $date))
            ->when($filters['to_date'] ?? null, fn($q, $date) => $q->where('journal_date', '<=', $date))
            ->when($filters['status'] ?? null, fn($q, $status) => $q->where('status', $status))
            ->when($filters['user_id'] ?? null, fn($q, $userId) => $q->where('creator_id', $userId))
            ->orderBy('journal_date', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            // Type and source come from the reference text, so they are compared here and not in the query.
            ->filter(fn($entry) => (!$type || JournalSource::type($entry->entry_type, $entry->reference_type) === $type)
                && (!$source || JournalSource::source($entry->entry_type, $entry->reference_type) === $source))
            ->values();
        // Shakir: journal listing by approval status. Computed per journal, so it is filtered here too.
        $approvalOn = \Workdo\Account\Services\JournalApproval::enabled((int) creatorId());
        if ($approval = $filters['approval'] ?? null) {
            $entries = $entries->filter(fn ($entry) => self::approvalStatus($entry, $approvalOn) === $approval)->values();
        }
        $entries->load('items.account');
        $users = $this->parties->users($entries->pluck('creator_id')->merge($entries->pluck('approved_by'))->filter()->unique()->all());
        $documents = $this->documents->forJournals($entries);

        return $entries->map(function ($entry) use ($users, $documents, $approvalOn) {
            $approvalStatus = self::approvalStatus($entry, $approvalOn);
            $totalDebit = $entry->items->sum('debit_amount');
            $totalCredit = $entry->items->sum('credit_amount');

            return [
                'id' => $entry->id,
                'journal_number' => $entry->journal_number ?? 'JE-' . $entry->id,
                'date' => $entry->journal_date,
                'reference_type' => $entry->reference_type,
                'description' => $entry->description,
                'created_by' => $users[(int) $entry->creator_id] ?? '',
                'type' => JournalSource::typeLabel(JournalSource::type($entry->entry_type, $entry->reference_type)),
                'source' => JournalSource::source($entry->entry_type, $entry->reference_type),
                'document' => $documents[$entry->id] ?? null,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'status' => $entry->status,
                'approval_status' => $approvalStatus,
                'approval_label' => __(self::APPROVAL_LABELS[$approvalStatus]),
                'approved_by' => $entry->approved_by ? ($users[(int) $entry->approved_by] ?? '') : '',
                'approved_at' => $entry->approved_at?->format('Y-m-d H:i'),
                'is_balanced' => abs($totalDebit - $totalCredit) < 0.01,
                'items' => $entry->items->map(fn($item) => [
                    'account_code' => $item->account->account_code ?? '',
                    'account_name' => $item->account->account_name ?? '',
                    'description' => $item->description,
                    'debit' => $item->debit_amount,
                    'credit' => $item->credit_amount,
                ]),
            ];
        });
    }

    public const APPROVAL_LABELS = [
        'approved' => 'Approved',
        'pending' => 'Pending approval',
        'not_required' => 'Not required',
        'not_applicable' => 'Not applicable',
    ];

    /**
     * Approval status of one journal for the journal report. Automatic journals come from documents that have their own
     * approval, so manual approval does not apply to them. A manual journal without an approver needed none: approval was
     * off, or it was posted before approval was switched on.
     */
    public static function approvalStatus($entry, bool $approvalOn): string
    {
        if ($entry->entry_type !== 'manual') {
            return 'not_applicable';
        }
        if ($entry->approved_by) {
            return 'approved';
        }

        return $approvalOn && $entry->status === 'draft' ? 'pending' : 'not_required';
    }

    /** People and sources found in this company's journals, for the filters of the journal report. */
    public function getJournalEntryOptions(): array
    {
        $creators = DB::table('journal_entries')->where('created_by', creatorId())->whereNotNull('creator_id')->distinct()->pluck('creator_id')->all();
        $sources = DB::table('journal_entries')->where('created_by', creatorId())->distinct()->get(['entry_type', 'reference_type'])
            ->map(fn ($journal) => JournalSource::source($journal->entry_type, $journal->reference_type))
            ->unique()->sort()->values()->all();

        return [
            'users' => collect($this->parties->users($creators))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->sortBy('name')->values()->all(),
            'sources' => $sources,
        ];
    }

    public function getAccountBalances($filters = [])
    {
        $asOfDate = $filters['as_of_date'] ?? date('Y-m-d');
        $accountType = $filters['account_type'] ?? null;
        $showZeroBalances = $filters['show_zero_balances'] ?? false;

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->orderBy('account_code')
            ->get();

        if ($accountType && trim($accountType)) {
            $accounts = $accounts->filter(function($account) use ($accountType) {
                return $this->getAccountTypeLabel($account->account_code) === $accountType;
            });
        }

        $grouped = [];
        $totals = ['debit' => 0, 'credit' => 0, 'net' => 0];

        foreach ($accounts as $account) {
            $balance = $this->calculateAccountBalance($account->id, $asOfDate);
            
            if (!$showZeroBalances && abs($balance) < 0.01) {
                continue;
            }

            $debit = $balance > 0 ? $balance : 0;
            $credit = $balance < 0 ? abs($balance) : 0;

            $type = $this->getAccountTypeLabel($account->account_code);

            if (!isset($grouped[$type])) {
                $grouped[$type] = ['accounts' => [], 'subtotal_debit' => 0, 'subtotal_credit' => 0, 'subtotal_net' => 0];
            }

            $grouped[$type]['accounts'][] = [
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'account_type' => $type,
                'debit' => $debit,
                'credit' => $credit,
                'net_balance' => $balance,
            ];

            $grouped[$type]['subtotal_debit'] += $debit;
            $grouped[$type]['subtotal_credit'] += $credit;
            $grouped[$type]['subtotal_net'] += $balance;

            $totals['debit'] += $debit;
            $totals['credit'] += $credit;
            $totals['net'] += $balance;
        }

        return [
            'grouped' => $grouped,
            'totals' => $totals,
            'as_of_date' => $asOfDate,
        ];
    }

    /** Debit-positive balances per account at the end of a date, cached per date for one request. */
    private array $ledgerBalances = [];

    /**
     * Balance at the end of $asOfDate by the finance reports' rule: the account's opening
     * balance plus every posted journal line up to that date. (The old code read debit/credit
     * columns that opening_balances does not have, so it always started from 0.)
     */
    private function calculateAccountBalance($accountId, $asOfDate)
    {
        $balances = $this->ledgerBalances[$asOfDate] ??= app(LedgerHelper::class)->balancesAsOf($asOfDate);
        if (array_key_exists((int) $accountId, $balances)) {
            return $balances[(int) $accountId];
        }

        // Accounts the finance reports leave out (not reportable): posted lines only.
        $balance = 0;

        $transactions = JournalEntryItem::join('journal_entries', 'journal_entry_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entry_items.account_id', $accountId)
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.created_by', creatorId())
            ->where('journal_entries.journal_date', '<=', $asOfDate)
            ->select(
                DB::raw('SUM(journal_entry_items.debit_amount) as total_debit'),
                DB::raw('SUM(journal_entry_items.credit_amount) as total_credit')
            )
            ->first();

        if ($transactions) {
            $balance += ($transactions->total_debit ?? 0) - ($transactions->total_credit ?? 0);
        }

        return $balance;
    }

    private function getAccountTypeLabel($accountCode)
    {
        $code = (int) $accountCode;
        if ($code >= 1000 && $code < 2000) return 'Assets';
        if ($code >= 2000 && $code < 3000) return 'Liabilities';
        if ($code >= 3000 && $code < 4000) return 'Equity';
        if ($code >= 4000 && $code < 5000) return 'Revenue';
        if ($code >= 5000 && $code < 6000) return 'Expenses';
        return 'Other';
    }

    public function getIncomeStatement($filters = [])
    {
        $fromDate = $filters['from_date'] ?? date('Y') . '-01-01';
        $toDate = $filters['to_date'] ?? date('Y') . '-12-31';
        $showZeroBalances = $filters['show_zero_balances'] ?? false;

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->where(function($q) {
                $q->whereBetween('account_code', [4000, 5999]);
            })
            ->orderBy('account_code')
            ->get();

        $revenue = [];
        $cogs = [];
        $expenses = [];
        $totalRevenue = 0;
        $totalCogs = 0;
        $totalExpenses = 0;

        foreach ($accounts as $account) {
            $balance = $this->getAccountBalanceForPeriod($account->id, $fromDate, $toDate);
            
            if (!$showZeroBalances && abs($balance) < 0.01) {
                continue;
            }

            $code = (int) $account->account_code;
            $item = [
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'amount' => abs($balance),
            ];

            if ($code >= 4000 && $code < 5000) {
                $revenue[] = $item;
                $totalRevenue += abs($balance);
            } elseif ($code >= 5000 && $code < 5100) {
                $cogs[] = $item;
                $totalCogs += abs($balance);
            } elseif ($code >= 5100 && $code < 6000) {
                $expenses[] = $item;
                $totalExpenses += abs($balance);
            }
        }

        $grossProfit = $totalRevenue - $totalCogs;
        $operatingIncome = $grossProfit - $totalExpenses;
        $netIncome = $operatingIncome;

        return [
            'revenue' => $revenue,
            'cogs' => $cogs,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenue,
            'total_cogs' => $totalCogs,
            'total_expenses' => $totalExpenses,
            'gross_profit' => $grossProfit,
            'operating_income' => $operatingIncome,
            'net_income' => $netIncome,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ];
    }

    private function getAccountBalanceForPeriod($accountId, $fromDate, $toDate)
    {
        $transactions = JournalEntryItem::join('journal_entries', 'journal_entry_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entry_items.account_id', $accountId)
            ->where('journal_entries.status', 'posted')
            ->where('journal_entries.created_by', creatorId())
            ->whereBetween('journal_entries.journal_date', [$fromDate, $toDate])
            ->select(
                DB::raw('SUM(journal_entry_items.credit_amount) as total_credit'),
                DB::raw('SUM(journal_entry_items.debit_amount) as total_debit')
            )
            ->first();

        return ($transactions->total_credit ?? 0) - ($transactions->total_debit ?? 0);
    }

    public function getCashFlow($filters = [])
    {
        $fromDate = $filters['from_date'] ?? date('Y') . '-01-01';
        $toDate = $filters['to_date'] ?? date('Y') . '-12-31';

        // Cash accounts as the finance reports and Cash Position find them; beginning cash is the
        // balance at the end of the day before the period, so the first day is not counted twice.
        $cashIds = collect(app(LedgerHelper::class)->accounts())->where('is_cash', true)->keys()->map(fn ($id) => (int) $id)->all();
        $dayBefore = date('Y-m-d', strtotime($fromDate.' -1 day'));
        $beginningCash = 0;
        foreach ($cashIds as $id) {
            $beginningCash += $this->calculateAccountBalance($id, $dayBefore);
        }

        $operating = $this->getCashFlowByCategory($fromDate, $toDate, 4000, 5999, $cashIds);
        $investing = $this->getCashFlowByCategory($fromDate, $toDate, 1000, 1999, $cashIds);
        $financing = $this->getCashFlowByCategory($fromDate, $toDate, 2000, 3999, $cashIds);

        $netCashFlow = $operating + $investing + $financing;
        $endingCash = $beginningCash + $netCashFlow;

        return [
            'beginning_cash' => $beginningCash,
            'operating' => $operating,
            'investing' => $investing,
            'financing' => $financing,
            'net_cash_flow' => $netCashFlow,
            'ending_cash' => $endingCash,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ];
    }

    private function getCashFlowByCategory($fromDate, $toDate, $codeStart, $codeEnd, array $cashIds = [])
    {
        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->whereBetween('account_code', [$codeStart, $codeEnd])
            ->whereNotIn('id', $cashIds)
            ->get();

        $total = 0;
        foreach ($accounts as $account) {
            $balance = $this->getAccountBalanceForPeriod($account->id, $fromDate, $toDate);
            $total += $balance;
        }

        return $total;
    }

    public function getExpenseReport($filters = [])
    {
        $fromDate = $filters['from_date'] ?? date('Y') . '-01-01';
        $toDate = $filters['to_date'] ?? date('Y') . '-12-31';
        if (($filters['cost_centre'] ?? null) || ($filters['split_by_cost_centre'] ?? false)) {
            return $this->costCentreExpenses($fromDate, $toDate, $filters);
        }

        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->whereBetween('account_code', [5000, 5999])
            ->orderBy('account_code')
            ->get();

        $expenses = [];
        $totalExpenses = 0;

        foreach ($accounts as $account) {
            $balance = $this->getAccountBalanceForPeriod($account->id, $fromDate, $toDate);
            
            if (abs($balance) < 0.01) {
                continue;
            }

            $expenses[] = [
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'amount' => abs($balance),
            ];

            $totalExpenses += abs($balance);
        }

        usort($expenses, fn($a, $b) => $b['amount'] <=> $a['amount']);

        return [
            'expenses' => $expenses,
            'total_expenses' => $totalExpenses,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ];
    }

    private function costCentreExpenses(string $fromDate, string $toDate, array $filters): array
    {
        $accounts = ChartOfAccount::where('created_by', creatorId())
            ->whereBetween('account_code', [5000, 5999])->orderBy('account_code')->get()->keyBy('id');
        $query = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$fromDate, $toDate])
            ->whereIn('i.account_id', $accounts->keys()->all() ?: [0])
            ->groupBy('i.account_id', 'i.cost_centre_id')
            ->selectRaw('i.account_id, i.cost_centre_id, SUM(i.debit_amount) - SUM(i.credit_amount) as net');
        if ($filter = \Workdo\Account\Services\CostCentres::filter($filters['cost_centre'] ?? null)) {
            $filter->apply($query, 'i');
        }
        $values = [];
        $centreIds = [];
        foreach ($query->get() as $row) {
            $key = $row->cost_centre_id === null ? 'none' : 'cc_'.$row->cost_centre_id;
            $values[(int) $row->account_id][$key] = (float) $row->net;
            if ($row->cost_centre_id !== null) {
                $centreIds[] = $row->cost_centre_id;
            }
        }
        $centres = \Workdo\Account\Models\CostCentre::forCompany()->whereIn('id', array_unique($centreIds))
            ->orderBy('code')->get(['id', 'code', 'name', 'is_active'])
            ->mapWithKeys(fn ($centre) => ['cc_'.$centre->id => $centre->code.' - '.$centre->name])->all();
        $expenses = [];
        $total = 0.0;
        foreach ($accounts as $id => $account) {
            $net = array_sum($values[$id] ?? []);
            if (abs($net) < 0.01) {
                continue;
            }
            $sign = $net < 0 ? -1 : 1;
            $amount = round(abs($net), 2);
            $expenses[] = ['account_code' => $account->account_code, 'account_name' => $account->account_name,
                'amount' => $amount,
                'breakdown' => array_map(fn ($value) => round($value * $sign, 2), $values[$id] ?? [])];
            $total += $amount;
        }
        usort($expenses, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return ['expenses' => $expenses, 'total_expenses' => round($total, 2),
            'from_date' => $fromDate, 'to_date' => $toDate, 'cost_centres' => $centres,
            'split_by_cost_centre' => (bool) ($filters['split_by_cost_centre'] ?? false),
            'notes' => $filter ? [__('Filtered by cost centre. Opening balances and balance sheet accounts are left out.')] : []];
    }
}
