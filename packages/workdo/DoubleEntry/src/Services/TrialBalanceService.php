<?php

namespace Workdo\DoubleEntry\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;

class TrialBalanceService
{
    private const RETAINED_EARNINGS_CODE = '3200';

    /**
     * Trial balance with opening, net movement and closing balance per account (Zoho layout).
     *
     * Balances are signed: positive = debit, negative = credit.
     * - Balance sheet accounts (1000-3999) carry their balance forward from all earlier periods.
     * - Income and expense accounts (4000-5999) start each calendar year at zero; their earlier-year
     *   results are added to the opening balance of Retained Earnings.
     * - Net debit / net credit is each account's net movement within the period.
     * - C1b (#63): an optional account-code range shows only those accounts. Balances are still worked out
     *   from the whole ledger, but the totals cover part of it, so a ranged report has no balance check
     *   (is_balanced is null) and carries account_range for the "Partial" label.
     */
    public function generateTrialBalance($fromDate, $toDate, ?string $codeFrom = null, ?string $codeTo = null)
    {
        $codeFrom = ($codeFrom ?? '') === '' ? null : $codeFrom;
        $codeTo = ($codeTo ?? '') === '' ? null : $codeTo;
        $partial = $codeFrom !== null || $codeTo !== null;
        $yearStart = Carbon::parse($fromDate)->startOfYear()->toDateString();

        $accounts = DB::select("
            SELECT
                coa.id,
                coa.account_code,
                coa.account_name,
                coa.normal_balance,
                COALESCE(coa.opening_balance, 0) as opening_balance,
                COALESCE(SUM(CASE WHEN je.status = 'posted' AND je.journal_date < ? THEN jei.debit_amount - jei.credit_amount ELSE 0 END), 0) as before_from,
                COALESCE(SUM(CASE WHEN je.status = 'posted' AND je.journal_date < ? THEN jei.debit_amount - jei.credit_amount ELSE 0 END), 0) as before_year,
                COALESCE(SUM(CASE WHEN je.status = 'posted' AND je.journal_date >= ? AND je.journal_date <= ? THEN jei.debit_amount - jei.credit_amount ELSE 0 END), 0) as period_net,
                COUNT(CASE WHEN je.status = 'posted' AND je.journal_date >= ? AND je.journal_date <= ? THEN 1 END) as period_lines
            FROM chart_of_accounts coa
            LEFT JOIN journal_entry_items jei ON coa.id = jei.account_id
            LEFT JOIN journal_entries je ON jei.journal_entry_id = je.id
            WHERE " . ChartOfAccount::reportableSql('coa') . "
              AND coa.created_by = ?
            GROUP BY coa.id, coa.account_code, coa.account_name, coa.normal_balance, coa.opening_balance
            ORDER BY coa.account_code ASC
        ", [$fromDate, $yearStart, $fromDate, $toDate, $fromDate, $toDate, creatorId()]);

        $rows = [];
        $priorYearsResult = 0.0;
        $retainedEarningsKey = null;

        foreach ($accounts as $account) {
            $openingBalance = (float) $account->opening_balance;
            $openingSigned = $account->normal_balance === 'debit' ? $openingBalance : -$openingBalance;
            $section = $this->section($account->account_code);

            if (in_array($section, ['income', 'expense'], true)) {
                $opening = (float) $account->before_from - (float) $account->before_year;
                $priorYearsResult += $openingSigned + (float) $account->before_year;
            } else {
                $opening = $openingSigned + (float) $account->before_from;
            }

            $rows[$account->id] = [
                'id' => $account->id,
                'account_code' => $account->account_code,
                'account_name' => $account->account_name,
                'section' => $section,
                'opening' => $opening,
                'period_net' => (float) $account->period_net,
                'period_lines' => (int) $account->period_lines,
            ];

            if ($account->account_code === self::RETAINED_EARNINGS_CODE) {
                $retainedEarningsKey = $account->id;
            }
        }

        if (abs($priorYearsResult) >= 0.005) {
            if ($retainedEarningsKey === null) {
                $retainedEarningsKey = 'retained-earnings';
                $rows[$retainedEarningsKey] = [
                    'id' => null,
                    'account_code' => self::RETAINED_EARNINGS_CODE,
                    'account_name' => __('Retained Earnings'),
                    'section' => 'equity',
                    'opening' => 0.0,
                    'period_net' => 0.0,
                    'period_lines' => 0,
                ];
            }
            $rows[$retainedEarningsKey]['opening'] += $priorYearsResult;
        }

        $totals = ['opening_debit' => 0, 'opening_credit' => 0, 'net_debit' => 0, 'net_credit' => 0, 'closing_debit' => 0, 'closing_credit' => 0];
        $accountsList = [];

        foreach ($rows as $row) {
            $opening = round($row['opening'], 2);
            $periodNet = round($row['period_net'], 2);
            $closing = round($opening + $periodNet, 2);

            if (abs($opening) < 0.005 && abs($closing) < 0.005 && $row['period_lines'] === 0) {
                continue;
            }
            $code = (string) $row['account_code'];
            if (($codeFrom !== null && strcmp($code, $codeFrom) < 0) || ($codeTo !== null && strcmp($code, $codeTo) > 0)) {
                continue;
            }

            $netDebit = max($periodNet, 0);
            $netCredit = max(-$periodNet, 0);

            $totals['opening_debit'] += max($opening, 0);
            $totals['opening_credit'] += max(-$opening, 0);
            $totals['net_debit'] += $netDebit;
            $totals['net_credit'] += $netCredit;
            $totals['closing_debit'] += max($closing, 0);
            $totals['closing_credit'] += max(-$closing, 0);

            $accountsList[] = [
                'id' => $row['id'],
                'account_code' => $row['account_code'],
                'account_name' => $row['account_name'],
                'section' => $row['section'],
                'opening_balance' => $opening,
                'net_debit' => $netDebit,
                'net_credit' => $netCredit,
                'closing_balance' => $closing,
            ];
        }

        usort($accountsList, fn ($a, $b) => strcmp((string) $a['account_code'], (string) $b['account_code']));
        $totals = array_map(fn ($value) => round($value, 2), $totals);

        $activeAccounts = ChartOfAccount::where('is_active', true)->where('created_by', creatorId())->count();
        $postedJournals = JournalEntry::where('status', 'posted')
            ->where('created_by', creatorId())
            ->whereBetween('journal_date', [$fromDate, $toDate])
            ->count();

        return [
            'accounts' => $accountsList,
            'totals' => $totals,
            'total_debit' => $totals['net_debit'],
            'total_credit' => $totals['net_credit'],
            'is_balanced' => $partial ? null : (abs($totals['net_debit'] - $totals['net_credit']) < 0.01
                && abs($totals['opening_debit'] - $totals['opening_credit']) < 0.01
                && abs($totals['closing_debit'] - $totals['closing_credit']) < 0.01),
            'account_range' => $partial ? ['from' => $codeFrom, 'to' => $codeTo] : null,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'diagnostics' => [
                'active_accounts' => $activeAccounts,
                'posted_journals' => $postedJournals,
                'has_accounts' => $activeAccounts > 0,
                'has_period_journals' => $postedJournals > 0,
            ],
        ];
    }

    /**
     * One account's transactions for a period (Zoho "Account Transactions"): the opening balance on the
     * day before $fromDate, each posted line with a running balance, period totals and the closing balance.
     * Uses the same opening rule as generateTrialBalance(), so it agrees with the account's trial balance row.
     * Balances are signed: positive = debit, negative = credit.
     */
    public function accountLedger(ChartOfAccount $account, $fromDate, $toDate, ?string $costCentre = null): array
    {
        $filter = \Workdo\Account\Services\CostCentres::filter($costCentre);
        $opening = round($this->openingBalance($account, $fromDate, $filter), 2);

        $lines = DB::table('journal_entry_items as jei')
            ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->leftJoin('users as contact', 'contact.id', '=', 'jei.contact_id')
            ->leftJoin('vendors as contact_vendor', 'contact_vendor.user_id', '=', 'jei.contact_id')
            ->leftJoin('customers as contact_customer', 'contact_customer.user_id', '=', 'jei.contact_id')
            ->where('jei.account_id', $account->id)
            ->where('je.created_by', creatorId())
            ->where('je.status', 'posted')
            ->whereBetween('je.journal_date', [$fromDate, $toDate])
            ->when($filter, fn ($query) => $filter->apply($query, 'jei'))
            ->orderBy('je.journal_date')
            ->orderBy('je.id')
            ->orderBy('jei.id')
            ->get(['jei.id', 'je.id as journal_entry_id', 'je.journal_date', 'je.journal_number', 'je.reference_type',
                'je.description as journal_description', 'jei.description', 'jei.debit_amount', 'jei.credit_amount', 'jei.cost_centre_id', 'contact.name as contact_name',
                'contact.type as contact_type', 'contact_vendor.company_name as contact_vendor_company', 'contact_customer.company_name as contact_customer_company']);

        $balance = $opening;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $centres = \Workdo\Account\Models\CostCentre::forCompany()->whereIn('id', $lines->pluck('cost_centre_id')->filter()->unique())->get()->keyBy('id');
        $transactions = $lines->map(function ($line) use (&$balance, &$totalDebit, &$totalCredit, $centres) {
            $debit = (float) $line->debit_amount;
            $credit = (float) $line->credit_amount;
            $balance = round($balance + $debit - $credit, 2);
            $totalDebit += $debit;
            $totalCredit += $credit;

            return [
                'id' => $line->id,
                'journal_entry_id' => $line->journal_entry_id,
                'date' => $line->journal_date,
                'journal_number' => $line->journal_number,
                'reference' => $line->reference_type,
                'description' => $line->description ?: $line->journal_description,
                'contact' => ($line->contact_type === 'vendor' ? $line->contact_vendor_company : $line->contact_customer_company) ?: $line->contact_name,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $balance,
                'cost_centre' => $line->cost_centre_id && isset($centres[$line->cost_centre_id])
                    ? $centres[$line->cost_centre_id]->code.' - '.$centres[$line->cost_centre_id]->name : __('Not assigned'),
            ];
        })->values()->all();

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'opening_balance' => $opening,
            'transactions' => $transactions,
            'total_debit' => round($totalDebit, 2),
            'total_credit' => round($totalCredit, 2),
            'closing_balance' => round($balance, 2),
        ];
    }

    /** Signed balance of one account on the day before $fromDate, by the trial balance rule. */
    public function openingBalance(ChartOfAccount $account, $fromDate, ?\Workdo\Account\Services\CostCentreFilter $filter = null): float
    {
        if ($filter) {
            $query = DB::table('journal_entry_items as jei')
                ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
                ->where('je.created_by', creatorId())->where('je.status', 'posted')
                ->where('jei.account_id', $account->id)->where('je.journal_date', '<', $fromDate);
            $filter->apply($query, 'jei');
            return (float) $query->sum(DB::raw('jei.debit_amount - jei.credit_amount'));
        }
        $yearStart = Carbon::parse($fromDate)->startOfYear()->toDateString();
        $movement = fn ($accountIds, $before) => (float) DB::table('journal_entry_items as jei')
            ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->whereIn('jei.account_id', $accountIds)
            ->where('je.status', 'posted')
            ->where('je.journal_date', '<', $before)
            ->sum(DB::raw('jei.debit_amount - jei.credit_amount'));
        $signedOpening = fn ($row) => $row->normal_balance === 'debit' ? (float) $row->opening_balance : -(float) $row->opening_balance;

        if (in_array($this->section($account->account_code), ['income', 'expense'], true)) {
            return $movement([$account->id], $fromDate) - $movement([$account->id], $yearStart);
        }

        $opening = $signedOpening($account) + $movement([$account->id], $fromDate);

        if ($account->account_code === self::RETAINED_EARNINGS_CODE) {
            // Earlier years' income and expense results belong to Retained Earnings.
            $resultAccounts = ChartOfAccount::where('created_by', $account->created_by)
                ->reportable()
                ->whereBetween('account_code', ['4000', '5999'])
                ->get(['id', 'account_code', 'normal_balance', 'opening_balance'])
                ->filter(fn ($row) => in_array($this->section($row->account_code), ['income', 'expense'], true));
            $opening += $resultAccounts->sum($signedOpening)
                + ($resultAccounts->isEmpty() ? 0 : $movement($resultAccounts->pluck('id')->all(), $yearStart));
        }

        return $opening;
    }

    private function section($accountCode): string
    {
        $code = (int) $accountCode;

        return match (true) {
            $code >= 1000 && $code <= 1999 => 'assets',
            $code >= 2000 && $code <= 2999 => 'liabilities',
            $code >= 3000 && $code <= 3999 => 'equity',
            $code >= 4000 && $code <= 4999 => 'income',
            $code >= 5000 && $code <= 5999 => 'expense',
            default => 'other',
        };
    }
}
