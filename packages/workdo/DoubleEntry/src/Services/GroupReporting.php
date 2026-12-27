<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;

/**
 * Shakir Step 5 stage S10 (PROVISIONAL): read-only group report across explicitly selected companies.
 *
 * Provisional rules, waiting for the accounts team:
 * - A company is included only when it is selected on the Group Reporting page AND it is the user's own
 *   company or it has granted this company access (an active GroupReportingGrant). Nothing else is reachable.
 * - The group chart is this company's chart. Another company's account is matched by the same account code
 *   and the same category (asset, liability, equity, revenue, expense). An account with figures and no match
 *   is listed under "Not mapped" in its company's column and is not in the combined column.
 * - Figures are not translated. A company whose base currency differs from this company's (or is not set)
 *   shows its own figures, and its figures are not in the combined column.
 * - Nothing is eliminated: balances and sales between group companies stay in. No journal is created.
 * Signs follow the Trial Balance: debit +, credit -. Each figure is rounded to the cent before it is added.
 */
class GroupReporting
{
    public const ENABLED = 'group_reporting_enabled';
    public const SELECTION = 'group_reporting_companies';
    private const SFP = ['assets', 'liabilities', 'equity'];
    private const PL = ['revenue', 'expenses'];

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    public static function currency(int $company): ?string
    {
        $value = trim((string) company_setting('defaultCurrency', $company));

        return $value === '' ? null : strtoupper($value);
    }

    /** Companies this company may include: itself and every company with an active grant to it. [id => name] */
    public function available(int $home): array
    {
        $ids = GroupReportingGrant::active()->where('grantee_company_id', $home)->pluck('created_by')->map(fn ($id) => (int) $id)->all();

        return User::where('type', 'company')->whereIn('id', array_unique(array_merge([$home], $ids)))
            ->orderByRaw('id = ? desc', [$home])->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** The saved selection, as company ids, in the saved order. */
    public static function selection(int $home): array
    {
        $ids = json_decode((string) company_setting(self::SELECTION, $home), true);

        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : [];
    }

    /**
     * An account name safe to show: another company's bank numbers are never shown in full (runs of 6 or more digits
     * keep their last four); this company's names follow the same bank-account rights as the other finance reports.
     */
    public static function safeAccountName(int $company, int $id, string $name, ?\Workdo\DoubleEntry\Services\FinanceReports\BankNameMask $mask = null): string
    {
        $mask ??= app(\Workdo\DoubleEntry\Services\FinanceReports\BankNameMask::class);

        return $company === (int) creatorId() ? $mask->glName($id, $name) : $mask->text($name, false);
    }

    /** Accounts of one company with their category, keyed by id. */
    private function accounts(int $company): array
    {
        $rows = DB::table('chart_of_accounts as coa')
            ->leftJoin('account_types as t', 't.id', '=', 'coa.account_type_id')
            ->leftJoin('account_categories as c', 'c.id', '=', 't.category_id')
            ->where('coa.created_by', $company)
            ->whereRaw(\Workdo\Account\Models\ChartOfAccount::reportableSql('coa'))
            ->orderBy('coa.account_code')
            ->get(['coa.id', 'coa.account_code', 'coa.account_name', 'coa.normal_balance', 'coa.opening_balance', 'c.type as category']);
        $accounts = [];
        $mask = app(\Workdo\DoubleEntry\Services\FinanceReports\BankNameMask::class);
        foreach ($rows as $row) {
            $code = (int) $row->account_code;
            $accounts[(int) $row->id] = [
                'id' => (int) $row->id, 'code' => (string) $row->account_code, 'name' => self::safeAccountName($company, (int) $row->id, (string) $row->account_name, $mask),
                'category' => $row->category ?: match (true) {
                    $code >= 1000 && $code < 2000 => 'assets', $code >= 2000 && $code < 3000 => 'liabilities',
                    $code >= 3000 && $code < 4000 => 'equity', $code >= 4000 && $code < 5000 => 'revenue',
                    $code >= 5000 && $code < 7000 => 'expenses', default => 'other',
                },
                'opening' => $row->normal_balance === 'credit' ? -(float) $row->opening_balance : (float) $row->opening_balance,
            ];
        }

        return $accounts;
    }

    /** Signed balance per account as of a date, and the movement between two dates. Posted journals only. */
    private function figures(int $company, array $accounts, string $from, string $to): array
    {
        $net = DB::table('journal_entry_items as jei')->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->where('je.created_by', $company)->where('je.status', 'posted')->where('je.journal_date', '<=', $to)
            ->groupBy('jei.account_id')->selectRaw('jei.account_id, SUM(jei.debit_amount) - SUM(jei.credit_amount) as net')->pluck('net', 'jei.account_id');
        $moves = DB::table('journal_entry_items as jei')->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->where('je.created_by', $company)->where('je.status', 'posted')->whereBetween('je.journal_date', [$from, $to])
            ->groupBy('jei.account_id')->selectRaw('jei.account_id, SUM(jei.debit_amount) - SUM(jei.credit_amount) as net')->pluck('net', 'jei.account_id');
        $balances = [];
        $movements = [];
        foreach ($accounts as $id => $account) {
            $balances[$id] = $account['opening'] + (float) ($net[$id] ?? 0);
            $movements[$id] = (float) ($moves[$id] ?? 0);
        }

        return [$balances, $movements];
    }

    /** Finance report "Group Report by Company (Provisional)". */
    public function report(array $filters): array
    {
        $home = creatorId();
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $notes = [
            __('Provisional (Shakir Step 5): group reporting rules are waiting for approval by the accounts team. This is a read-only preview: no elimination or consolidation journal is made and no company\'s books change.'),
            __('Only companies selected on the Group Reporting page are shown, and only this company or companies that have granted this company access. Revoking a grant removes that company at once.'),
            __('Accounts are matched to this company\'s chart by account code and category. Accounts with figures that do not match are listed as not mapped and are not in the combined column.'),
            __('Figures are not translated. A company with another base currency, or none set, is shown in its own currency and is not in the combined column.'),
            __('Nothing is eliminated: balances and transactions between group companies are still included. Signs: debit +, credit -. Each figure is rounded to the cent before it is added.'),
            __('This is not a consolidated statement. The combined column only adds figures side by side; it has no currency translation, no eliminations and no ownership adjustments.'),
        ];
        $baseColumns = [
            ['key' => 'section', 'label' => __('Section'), 'type' => 'text'],
            ['key' => 'code', 'label' => __('Code'), 'type' => 'text'],
            ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
        ];
        if (!self::enabled($home)) {
            return ['columns' => $baseColumns, 'rows' => [], 'summary' => [], 'notes' => [__('Group reporting is switched off for this company. A user with the right to manage group reporting can switch it on on the Group Reporting page.')]];
        }
        if (!Auth::user()?->can('manage-group-reporting')) {
            return ['columns' => $baseColumns, 'rows' => [], 'summary' => [], 'notes' => [__('You do not have the right to see the group report.')]];
        }

        $homeCurrency = self::currency($home);
        $available = $this->available($home);
        $selected = self::selection($home);
        $included = array_values(array_filter($selected, fn ($id) => isset($available[$id])));
        $dropped = array_values(array_diff($selected, $included));

        $chart = $this->accounts($home);
        $groupByKey = [];
        foreach ($chart as $account) {
            $groupByKey[$account['code'].'|'.$account['category']] = $account;
        }
        $companies = [];
        foreach ($included as $company) {
            $accounts = $company === $home ? $chart : $this->accounts($company);
            [$balances, $movements] = $this->figures($company, $accounts, $from, $to);
            $currency = self::currency($company);
            $companies[$company] = [
                'name' => $available[$company], 'currency' => $currency, 'accounts' => $accounts, 'balances' => $balances, 'movements' => $movements,
                'in_combined' => $currency !== null && $homeCurrency !== null && $currency === $homeCurrency,
            ];
        }

        $columns = $baseColumns;
        foreach ($companies as $id => $c) {
            // A company in another (or no) currency is shown as plain numbers, so it never carries this company's currency sign.
            $columns[] = ['key' => 'c'.$id, 'label' => $c['name'].' ('.($c['currency'] ?? __('currency not set')).')', 'type' => $c['in_combined'] ? 'money' : 'number'];
        }
        $columns[] = ['key' => 'combined', 'label' => '', 'type' => 'money'];       // label set below, once it is known whether the total is partial

        $rows = [];
        $unmapped = 0;
        $unmappedByCompany = [];
        $combinedProfit = 0.0;
        $tbGaps = 0;
        foreach (['sfp' => [self::SFP, 'balances'], 'pl' => [self::PL, 'movements']] as $statement => [$categories, $kind]) {
            $isPl = $statement === 'pl';
            $rows[] = ['section' => $isPl ? __('Profit and loss').' ('.$from.' - '.$to.')' : __('Balance sheet').' ('.__('as of').' '.$to.')', '_style' => 'header'];
            $lines = [];
            $notMapped = [];
            foreach ($companies as $id => $c) {
                foreach ($c['accounts'] as $accountId => $account) {
                    if (!in_array($account['category'], $categories, true)) {
                        continue;
                    }
                    $value = round($c[$kind][$accountId] ?? 0, 2);
                    $group = $groupByKey[$account['code'].'|'.$account['category']] ?? null;
                    if (!$group) {
                        if (abs($value) >= 0.005) {
                            $notMapped[] = ['company' => $id, 'account' => $account, 'value' => $value];
                        }
                        continue;
                    }
                    $lines[$group['code'].'|'.$group['category']] ??= ['group' => $group, 'values' => [], 'ids' => []];
                    $lines[$group['code'].'|'.$group['category']]['values'][$id] = round(($lines[$group['code'].'|'.$group['category']]['values'][$id] ?? 0) + $value, 2);
                    if ($id === $home) {
                        $lines[$group['code'].'|'.$group['category']]['ids'][] = $accountId;
                    }
                }
            }
            ksort($lines, SORT_NATURAL);
            $totals = [];
            $mappedTotals = [];
            foreach ($lines as $line) {
                if (!array_filter($line['values'], fn ($v) => abs($v) >= 0.005)) {
                    continue;
                }
                $row = ['code' => $line['group']['code'], 'account' => $line['group']['name']];
                foreach ($companies as $id => $c) {
                    $row['c'.$id] = $line['values'][$id] ?? null;
                    $totals[$id] = ($totals[$id] ?? 0) + ($line['values'][$id] ?? 0);
                    $mappedTotals[$id] = ($mappedTotals[$id] ?? 0) + ($line['values'][$id] ?? 0);
                }
                $row['combined'] = $this->combine($companies, $line['values']);
                if ($line['ids']) {
                    $row['_drill'] = ['c'.$home => DrillDown::ledger($line['ids'], $isPl ? $from : null, $to)];
                }
                $rows[] = $row;
            }
            if (!$isPl) {
                // Profit and loss to date (income and expense balances up to the end date), so the balance sheet nets to 0.
                $row = ['account' => __('Profit and loss to date (income and expense accounts)')];
                $values = [];
                foreach ($companies as $id => $c) {
                    $values[$id] = round(array_sum(array_map(fn ($a) => in_array($a['category'], self::PL, true) ? ($c['balances'][$a['id']] ?? 0) : 0, $c['accounts'])), 2);
                    $row['c'.$id] = $values[$id];
                    $totals[$id] = ($totals[$id] ?? 0) + $values[$id];
                    $mappedTotals[$id] = ($mappedTotals[$id] ?? 0) + $values[$id];
                }
                $row['combined'] = $this->combine($companies, $values);
                $rows[] = $row + ['_style' => 'subtotal'];
            }
            $unmapped += count($notMapped);
            foreach ($notMapped as $n) {
                $unmappedByCompany[$n['company']] = ($unmappedByCompany[$n['company']] ?? ['count' => 0, 'amount' => 0.0]);
                $unmappedByCompany[$n['company']]['count']++;
                $unmappedByCompany[$n['company']]['amount'] += $n['value'];
                $totals[$n['company']] = ($totals[$n['company']] ?? 0) + $n['value'];
                $rows[] = ['section' => __('Not mapped'), 'code' => $n['account']['code'], 'account' => $n['account']['name'].' ('.$companies[$n['company']]['name'].')',
                    'c'.$n['company'] => $n['value'], 'combined' => null, '_style' => 'warning'];
            }
            $total = ['account' => $isPl ? __('Profit (-) or loss (+) for the period, all accounts') : __('Balance sheet accounts plus profit and loss to date (0 when the trial balance balances)')];
            foreach ($companies as $id => $c) {
                $total['c'.$id] = round($totals[$id] ?? 0, 2);
                if (!$isPl && abs($total['c'.$id]) >= 0.01) {
                    $tbGaps++;
                }
            }
            // The combined total adds the mapped lines only; the not-mapped figures are in their company's total.
            $total['combined'] = $this->combine($companies, array_map(fn ($v) => round($v, 2), $mappedTotals));
            if ($notMapped) {
                $total['account'] .= ' - '.__('combined column: mapped accounts only');
            }
            if ($isPl) {
                $combinedProfit = $total['combined'];
            }
            $rows[] = $total + ['_style' => 'total'];
        }

        $leftOut = array_filter($companies, fn ($c) => !$c['in_combined']);
        $partial = $leftOut || $dropped || $unmapped > 0;
        // What the combined column leaves out comes first, so it is seen before any figure (screen, print and Excel).
        $top = [];
        if ($partial) {
            $top[] = ['section' => __('Partial combined total: read this first'), '_style' => 'header'];
            foreach ($leftOut as $c) {
                $top[] = ['section' => __('Company not added'), 'account' => $c['currency'] === null
                    ? __(':company has no base currency set: its figures are not translated or added.', ['company' => $c['name']])
                    : __(':company reports in :currency, not :home: its figures are not translated or added.', ['company' => $c['name'], 'currency' => $c['currency'], 'home' => $homeCurrency ?? __('currency not set')]), '_style' => 'warning'];
            }
            foreach ($dropped as $id) {
                $top[] = ['section' => __('Company not read'), 'account' => __('Company #:id is selected but no longer shares its figures with this company: it is not included.', ['id' => $id]), '_style' => 'warning'];
            }
            foreach ($unmappedByCompany as $id => $u) {
                $top[] = ['section' => __('Not mapped'), 'account' => __(':company: :count account(s) not mapped, net :amount (debit +, credit -), not in the combined column.', ['company' => $companies[$id]['name'], 'count' => $u['count'], 'amount' => number_format(round($u['amount'], 2), 2)]),
                    'c'.$id => round($u['amount'], 2), '_style' => 'warning'];
            }
        }
        $rows = array_merge($top, $rows);
        if (!$companies) {
            $notes[] = __('No company is selected. Choose the companies on the Group Reporting page.');
        }
        $columns[array_key_last($columns)]['label'] = $partial
            ? __('Partial combined total (:currency) - see the companies and accounts left out', ['currency' => $homeCurrency ?? __('currency not set')])
            : __('Combined total (:currency)', ['currency' => $homeCurrency ?? __('currency not set')]);
        if ($partial) {
            array_unshift($notes, __('PARTIAL COMBINED TOTAL: :companies company(ies) are not added and :accounts account(s) are not mapped. The combined column does not cover the whole group.', ['companies' => count($leftOut) + count($dropped), 'accounts' => $unmapped]));
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Combined total'), 'value' => $partial ? __('Partial') : __('Complete'), 'type' => 'text', 'warning' => $partial],
                ['label' => __('Companies included'), 'value' => count($companies), 'type' => 'number'],
                ['label' => __('Companies in the combined column'), 'value' => count($companies) - count($leftOut), 'type' => 'number'],
                ['label' => __('Companies not added (other or missing currency)'), 'value' => count($leftOut), 'type' => 'number', 'warning' => count($leftOut) > 0],
                ['label' => __('Selected companies no longer shared'), 'value' => count($dropped), 'type' => 'number', 'warning' => count($dropped) > 0],
                ['label' => __('Accounts not mapped'), 'value' => $unmapped, 'type' => 'number', 'warning' => $unmapped > 0],
                ['label' => __('Net amount not mapped (all companies, own currencies)'), 'value' => round(array_sum(array_column($unmappedByCompany, 'amount')), 2), 'type' => 'number', 'warning' => $unmapped > 0],
                ['label' => __('Companies whose trial balance does not balance'), 'value' => $tbGaps, 'type' => 'number', 'warning' => $tbGaps > 0],
                ['label' => $partial ? __('Partial combined profit (-) or loss (+)') : __('Combined profit (-) or loss (+)'), 'value' => $combinedProfit, 'type' => 'money', 'warning' => $combinedProfit === null || $leftOut || $unmapped > 0],
            ],
            'notes' => $notes,
        ];
    }

    /** Sum of the rounded figures of the companies that can be added; null when there is none. */
    private function combine(array $companies, array $values): ?float
    {
        $sum = null;
        foreach ($companies as $id => $c) {
            if ($c['in_combined'] && array_key_exists($id, $values) && $values[$id] !== null) {
                $sum = ($sum ?? 0) + $values[$id];
            }
        }

        return $sum === null ? null : round($sum, 2);
    }
}
