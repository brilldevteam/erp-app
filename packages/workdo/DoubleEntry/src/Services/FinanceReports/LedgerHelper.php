<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Shared ledger maths for the finance reports.
 *
 * Signs follow the Trial Balance: positive = debit, negative = credit. The account's master
 * opening balance (chart_of_accounts.opening_balance, signed by its normal balance) is added
 * to every "as of" balance, the same way TrialBalanceService does it. Only posted journals count.
 */
class LedgerHelper
{
    public const AR_CONTROL_CODE = '1100';
    public const AP_CONTROL_CODE = '2000';

    private ?array $accounts = null;

    /** All accounts of the company that are active or still carry figures, keyed by id, with their classification. */
    public function accounts(): array
    {
        if ($this->accounts !== null) {
            return $this->accounts;
        }

        $cashGlIds = DB::table('bank_accounts')
            ->where('created_by', creatorId())
            ->whereNotNull('gl_account_id')
            ->pluck('gl_account_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $rows = DB::table('chart_of_accounts as coa')
            ->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
            ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
            ->where('coa.created_by', creatorId())
            ->whereRaw(\Workdo\Account\Models\ChartOfAccount::reportableSql('coa'))
            ->orderBy('coa.account_code')
            ->get([
                'coa.id', 'coa.account_code', 'coa.account_name', 'coa.normal_balance', 'coa.opening_balance',
                't.code as type_code', 't.name as type_name', 'c.type as category',
            ]);

        $this->accounts = [];
        $mask = app(BankNameMask::class);
        foreach ($rows as $row) {
            $code = (int) $row->account_code;
            $category = $row->category ?: $this->categoryFromCode($code);
            $typeCode = strtoupper((string) $row->type_code);
            $opening = (float) $row->opening_balance;

            $this->accounts[(int) $row->id] = [
                'id' => (int) $row->id,
                'code' => (string) $row->account_code,
                'name' => (string) $row->account_name,
                'label' => $row->account_code.' - '.$row->account_name,
                'category' => $category,
                'type_code' => $typeCode,
                'type_name' => (string) $row->type_name,
                'opening' => $row->normal_balance === 'credit' ? -$opening : $opening,
                'is_cash' => $category === 'assets'
                    && (in_array((int) $row->id, $cashGlIds, true) || ($code >= 1000 && $code <= 1099)),
                'is_accumulated_depreciation' => $category === 'assets'
                    && ($typeCode === 'FA' || ($code >= 1600 && $code <= 1999))
                    && ($row->normal_balance === 'credit' || preg_match('/acc(umulated|\.)?\s*dep/i', (string) $row->account_name)),
            ];
            // Bank numbers inside bank and cash account names are hidden from users who may not see that bank account.
            $id = (int) $row->id;
            $name = $mask->glName($id, (string) $row->account_name, $this->accounts[$id]['is_cash']);
            $this->accounts[$id]['name'] = $name;
            $this->accounts[$id]['label'] = $row->account_code.' - '.$name;
        }

        return $this->accounts;
    }

    public function account(int $id): ?array
    {
        return $this->accounts()[$id] ?? null;
    }

    public function accountByCode(string $code): ?array
    {
        foreach ($this->accounts() as $account) {
            if ($account['code'] === $code) {
                return $account;
            }
        }

        return null;
    }

    /** Net movement (debit - credit) per account between two dates, both inclusive. */
    public function movements(string $from, string $to, ?string $project = null): array
    {
        $result = [];
        foreach ($this->periodTotals($from, $to, $project) as $id => $totals) {
            $result[$id] = $totals['debit'] - $totals['credit'];
        }

        return $result;
    }

    /** Debit and credit totals per account between two dates, both inclusive. */
    public function periodTotals(string $from, string $to, ?string $project = null): array
    {
        // C1b: optional project ('none' = lines without one); null or '' keeps the full ledger.
        $rows = DB::table('journal_entry_items as jei')
            ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->where('je.created_by', creatorId())
            ->where('je.status', 'posted')
            ->whereBetween('je.journal_date', [$from, $to])
            ->when($project === 'none', fn ($q) => $q->whereNull('jei.project_id'))
            ->when($project !== null && ctype_digit($project), fn ($q) => $q->where('jei.project_id', (int) $project))
            ->groupBy('jei.account_id')
            ->selectRaw('jei.account_id, SUM(jei.debit_amount) as debit, SUM(jei.credit_amount) as credit')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->account_id] = ['debit' => (float) $row->debit, 'credit' => (float) $row->credit];
        }

        return $result;
    }

    /** Signed balance per account at the end of the given date (opening + all posted lines up to it). */
    public function balancesAsOf(string $date): array
    {
        $rows = DB::table('journal_entry_items as jei')
            ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->where('je.created_by', creatorId())
            ->where('je.status', 'posted')
            ->where('je.journal_date', '<=', $date)
            ->groupBy('jei.account_id')
            ->selectRaw('jei.account_id, SUM(jei.debit_amount) - SUM(jei.credit_amount) as net')
            ->pluck('net', 'jei.account_id');

        $result = [];
        foreach ($this->accounts() as $id => $account) {
            $result[$id] = $account['opening'] + (float) ($rows[$id] ?? 0);
        }

        return $result;
    }

    /** Profit for a period: revenue minus expenses (positive = profit). */
    public function profit(string $from, string $to): float
    {
        $profit = 0.0;
        foreach ($this->movements($from, $to) as $id => $movement) {
            $account = $this->account($id);
            if ($account && in_array($account['category'], ['revenue', 'expenses'], true)) {
                $profit -= $movement;
            }
        }

        return $profit;
    }

    /**
     * The periods a statement compares: the selected one, the one just before it, the same one last
     * year, and the year to date for both years. Each is [from, to].
     */
    public static function comparisonPeriods(string $fromDate, string $toDate): array
    {
        $from = Carbon::parse($fromDate);
        $to = Carbon::parse($toDate);
        // Whole months (a month, quarter or year): the prior period is the same number of months before.
        // Any other range: the same number of days before.
        $wholeMonths = $from->day === 1 && $to->isSameDay($to->copy()->endOfMonth());
        $months = ($to->year - $from->year) * 12 + ($to->month - $from->month) + 1;
        $priorStart = $wholeMonths
            ? $from->copy()->subMonthsNoOverflow($months)
            : $from->copy()->subDays((int) $from->diffInDays($to) + 1);

        return [
            'current' => [$from->toDateString(), $to->toDateString()],
            'prior_period' => [$priorStart->toDateString(), $from->copy()->subDay()->toDateString()],
            'prior_year' => [$from->copy()->subYear()->toDateString(), $to->copy()->subYear()->toDateString()],
            'ytd' => [$to->copy()->startOfYear()->toDateString(), $to->toDateString()],
            'prior_ytd' => [$to->copy()->subYear()->startOfYear()->toDateString(), $to->copy()->subYear()->toDateString()],
        ];
    }

    /** Ids of the accounts for which the test is true. */
    public function idsWhere(callable $test): array
    {
        return array_keys(array_filter($this->accounts(), $test));
    }

    /** Income statement group of a revenue/expense account. */
    public function incomeGroup(array $account): ?string
    {
        if ($account['category'] === 'revenue') {
            return $account['type_code'] === 'OI' ? 'other_income' : 'revenue';
        }
        if ($account['category'] !== 'expenses') {
            return null;
        }

        return match ($account['type_code']) {
            'COGS' => 'cost_of_sales',
            'FE' => 'finance_costs',
            'TE' => 'tax',
            'OE', 'AE', 'OX', 'EXPENSE' => 'operating_expenses',
            default => ((int) $account['code'] >= 5000 && (int) $account['code'] <= 5099) ? 'cost_of_sales' : 'operating_expenses',
        };
    }

    private function categoryFromCode(int $code): string
    {
        return match (true) {
            $code >= 1000 && $code < 2000 => 'assets',
            $code >= 2000 && $code < 3000 => 'liabilities',
            $code >= 3000 && $code < 4000 => 'equity',
            $code >= 4000 && $code < 5000 => 'revenue',
            $code >= 5000 && $code < 7000 => 'expenses',
            default => 'other',
        };
    }
}
