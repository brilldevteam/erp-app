<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\DoubleEntry\Models\IfrsAccountMapping;
use Workdo\DoubleEntry\Models\IfrsLine;
use Workdo\DoubleEntry\Models\IfrsMappingRule;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * Shakir Step 5 stage S1 (PROVISIONAL): statement lines and a manual account-to-line mapping, used only to
 * preview statements. Nothing is mapped automatically, nothing is posted, and the existing reports do not
 * read the mapping. Off for a company unless `ifrs_mapping_enabled` is "on".
 */
class IfrsMapping
{
    public const ENABLED = 'ifrs_mapping_enabled';

    /** Account categories that belong on each statement. */
    private const STATEMENT_CATEGORIES = ['sfp' => ['assets', 'liabilities', 'equity'], 'pl' => ['revenue', 'expenses']];

    /**
     * A starter list added only when the user asks for it: line names only, no accounts mapped. Taken from the
     * minimum line items listed in IAS 1 paragraphs 54 and 82 as a draft for the accountants to change; it is
     * not a claim that statements built from it comply with IFRS.
     */
    public const STARTER = [
        ['sfp', 'Non-current assets', 'SFP-PPE', 'Property, plant and equipment', 'debit'],
        ['sfp', 'Non-current assets', 'SFP-INTANG', 'Intangible assets', 'debit'],
        ['sfp', 'Non-current assets', 'SFP-NCFA', 'Other non-current financial assets', 'debit'],
        ['sfp', 'Current assets', 'SFP-INV', 'Inventories', 'debit'],
        ['sfp', 'Current assets', 'SFP-TR', 'Trade and other receivables', 'debit'],
        ['sfp', 'Current assets', 'SFP-PREPAY', 'Prepayments and advances', 'debit'],
        ['sfp', 'Current assets', 'SFP-CASH', 'Cash and cash equivalents', 'debit'],
        ['sfp', 'Equity', 'SFP-CAP', 'Share capital', 'credit'],
        ['sfp', 'Equity', 'SFP-RES', 'Reserves and current accounts', 'credit'],
        ['sfp', 'Non-current liabilities', 'SFP-NCBOR', 'Non-current borrowings', 'credit'],
        ['sfp', 'Non-current liabilities', 'SFP-EOSB', 'Employee end of service benefits', 'credit'],
        ['sfp', 'Current liabilities', 'SFP-TP', 'Trade and other payables', 'credit'],
        ['sfp', 'Current liabilities', 'SFP-CBOR', 'Current borrowings', 'credit'],
        ['sfp', 'Current liabilities', 'SFP-TAX', 'Current tax liabilities', 'credit'],
        ['pl', 'Revenue', 'PL-REV', 'Revenue', 'credit'],
        ['pl', 'Cost of sales', 'PL-COS', 'Cost of sales', 'debit'],
        ['pl', 'Other income', 'PL-OI', 'Other income', 'credit'],
        ['pl', 'Operating expenses', 'PL-ADMIN', 'General and administrative expenses', 'debit'],
        ['pl', 'Operating expenses', 'PL-SELL', 'Selling and marketing expenses', 'debit'],
        ['pl', 'Finance costs', 'PL-FIN', 'Finance costs', 'debit'],
        ['pl', 'Income tax', 'PL-TAX', 'Income tax expense', 'debit'],
    ];

    public function __construct(private LedgerHelper $ledger)
    {
    }

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** Adds the starter lines whose code the company does not have yet. Returns how many were added. */
    public function addStarterLines(int $company): int
    {
        return DB::transaction(function () use ($company) {
            $existing = IfrsLine::where('created_by', $company)->lockForUpdate()->pluck('code')->map(fn ($c) => strtoupper($c))->all();
            $order = (int) IfrsLine::where('created_by', $company)->max('sort_order');
            $added = 0;
            foreach (self::STARTER as [$statement, $section, $code, $name, $presentation]) {
                if (in_array($code, $existing, true)) {
                    continue;
                }
                $order += 10;
                app(AuditTrail::class)->created(fn () => IfrsLine::create([
                    'statement' => $statement, 'section' => $section, 'code' => $code, 'name' => $name, 'presentation' => $presentation,
                    'sort_order' => $order, 'creator_id' => Auth::id(), 'created_by' => $company,
                ]));
                $added++;
            }

            return $added;
        });
    }

    /** Links an account to a line, or removes its link when $lineId is null. The account's category must suit the statement. */
    public function map(int $company, int $accountId, ?int $lineId): void
    {
        $account = $this->ledger->account($accountId);
        if (!$account || !DB::table('chart_of_accounts')->where('id', $accountId)->where('created_by', $company)->exists()) {
            throw ValidationException::withMessages(['account_id' => __('The selected account is not available.')]);
        }
        $current = IfrsAccountMapping::where('created_by', $company)->where('account_id', $accountId)->first();
        if ($lineId === null) {
            if ($current) {
                app(AuditTrail::class)->affecting([$current], fn () => $current->delete());
            }

            return;
        }
        if (in_array($accountId, $this->parentIds($company), true)) {
            throw ValidationException::withMessages(['account_id' => __(':account has sub-accounts. Map its sub-accounts instead.', ['account' => $account['label']])]);
        }
        $line = IfrsLine::where('created_by', $company)->find($lineId)
            ?? throw ValidationException::withMessages(['ifrs_line_id' => __('The selected statement line is not available.')]);
        if (!in_array($account['category'], self::STATEMENT_CATEGORIES[$line->statement] ?? [], true)) {
            throw ValidationException::withMessages(['ifrs_line_id' => $line->statement === 'pl'
                ? __(':account is a balance sheet account. Choose a line of the statement of financial position.', ['account' => $account['label']])
                : __(':account is an income or expense account. Choose a line of the statement of profit or loss.', ['account' => $account['label']])]);
        }
        if ($current) {
            app(AuditTrail::class)->record($current, 'changed', fn () => $current->update(['ifrs_line_id' => $line->id]));
        } else {
            app(AuditTrail::class)->created(fn () => IfrsAccountMapping::create(['account_id' => $accountId, 'ifrs_line_id' => $line->id, 'creator_id' => Auth::id(), 'created_by' => $company]));
        }
    }

    /** D4d: adds a default rule. A rule needs a category, a code prefix or both, and its category must suit the line's statement. */
    public function storeRule(int $company, array $data): IfrsMappingRule
    {
        $category = ($data['category'] ?? '') !== '' ? (string) $data['category'] : null;
        $prefix = ($data['code_prefix'] ?? '') !== '' ? trim((string) $data['code_prefix']) : null;
        if ($category === null && $prefix === null) {
            throw ValidationException::withMessages(['code_prefix' => __('Give an account category, a code prefix or both.')]);
        }
        $line = IfrsLine::where('created_by', $company)->find((int) ($data['ifrs_line_id'] ?? 0))
            ?? throw ValidationException::withMessages(['ifrs_line_id' => __('The selected statement line is not available.')]);
        if ($category !== null && !in_array($category, self::STATEMENT_CATEGORIES[$line->statement] ?? [], true)) {
            throw ValidationException::withMessages(['category' => __('This category does not belong on the statement of the chosen line.')]);
        }
        $priority = (int) ($data['priority'] ?? 100);
        $duplicate = IfrsMappingRule::where('created_by', $company)->where('priority', $priority)
            ->where(fn ($q) => $category === null ? $q->whereNull('category') : $q->where('category', $category))
            ->where(fn ($q) => $prefix === null ? $q->whereNull('code_prefix') : $q->where('code_prefix', $prefix))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['priority' => __('A rule with the same category, prefix and priority already exists.')]);
        }

        return app(AuditTrail::class)->created(fn () => IfrsMappingRule::create([
            'category' => $category, 'code_prefix' => $prefix, 'ifrs_line_id' => $line->id, 'priority' => $priority,
            'creator_id' => Auth::id(), 'created_by' => $company,
        ]));
    }

    /**
     * D4d: the line each account uses. Manual mapping first; else the matching rule with the lowest priority number,
     * the longer prefix winning within one priority; two different lines tied at the top is a conflict and the account
     * stays unmapped. Accounts with sub-accounts are never mapped. Codes are compared as written, not as numbers.
     *
     * @return array<int, array{line: ?int, source: string, rule: ?int}>
     */
    public function resolve(int $company): array
    {
        $accounts = $this->ledger->accounts();
        $manual = IfrsAccountMapping::where('created_by', $company)->pluck('ifrs_line_id', 'account_id')->map(fn ($v) => (int) $v)->all();
        $statements = IfrsLine::where('created_by', $company)->pluck('statement', 'id')->all();
        $rules = IfrsMappingRule::where('created_by', $company)->orderBy('priority')->orderBy('id')->get();
        $parents = array_flip($this->parentIds($company));
        $result = [];
        foreach ($accounts as $id => $account) {
            if (isset($parents[$id])) {
                $result[$id] = ['line' => null, 'source' => 'parent', 'rule' => null];
                continue;
            }
            if (isset($manual[$id])) {
                $result[$id] = ['line' => $manual[$id], 'source' => 'manual', 'rule' => null];
                continue;
            }
            $best = null;
            $tied = [];
            foreach ($rules as $rule) {
                $statement = $statements[$rule->ifrs_line_id] ?? null;
                if (!$statement || !in_array($account['category'], self::STATEMENT_CATEGORIES[$statement], true)
                    || ($rule->category !== null && $rule->category !== $account['category'])
                    || ($rule->code_prefix !== null && !str_starts_with($account['code'], $rule->code_prefix))) {
                    continue;
                }
                $rank = [$rule->priority, -strlen((string) $rule->code_prefix), $rule->category === null ? 1 : 0];
                if ($best === null || $rank < $best[0]) {
                    $best = [$rank, $rule];
                    $tied = [$rule->ifrs_line_id => true];
                } elseif ($rank === $best[0]) {
                    $tied[$rule->ifrs_line_id] = true;
                }
            }
            $result[$id] = match (true) {
                $best === null => ['line' => null, 'source' => 'unmapped', 'rule' => null],
                count($tied) > 1 => ['line' => null, 'source' => 'conflict', 'rule' => null],
                default => ['line' => (int) $best[1]->ifrs_line_id, 'source' => 'rule', 'rule' => (int) $best[1]->id],
            };
        }

        return $result;
    }

    /** Accounts of the company that have sub-accounts. */
    private function parentIds(int $company): array
    {
        return DB::table('chart_of_accounts')->where('created_by', $company)->whereNotNull('parent_account_id')
            ->distinct()->pluck('parent_account_id')->map(fn ($v) => (int) $v)->all();
    }

    private static function sourceLabel(string $source): string
    {
        return match ($source) {
            'manual' => __('Manual'), 'rule' => __('Rule'), 'conflict' => __('Rules conflict'), 'parent' => __('Has sub-accounts'), default => __('Not mapped'),
        };
    }

    /**
     * The statements built from the mapping: financial position at the end date, profit or loss for the period, each
     * with the same period one year earlier. Unmapped accounts with figures are listed, and checks compare the result
     * with the ledger.
     */
    public function preview(array $filters): array
    {
        $company = creatorId();
        if (!self::enabled($company)) {
            return ['columns' => [['key' => 'line', 'label' => __('Line'), 'type' => 'text']], 'rows' => [], 'summary' => [],
                'notes' => [__('IFRS mapping is switched off for this company. A user with the right to manage IFRS mapping can switch it on on the IFRS mapping page.')]];
        }
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $priorFrom = Carbon::parse($from)->subYear()->toDateString();
        $priorTo = Carbon::parse($to)->subYear()->toDateString();
        $accounts = $this->ledger->accounts();
        $balances = $this->ledger->balancesAsOf($to);
        $movements = $this->ledger->movements($from, $to);
        $priorBalances = $this->ledger->balancesAsOf($priorTo);
        $priorMovements = $this->ledger->movements($priorFrom, $priorTo);
        $lines = IfrsLine::where('created_by', $company)->orderBy('statement')->orderBy('sort_order')->orderBy('code')->get();
        $resolved = $this->resolve($company);
        $mapped = array_filter(array_map(fn ($r) => $r['line'], $resolved));
        $rows = [];
        $summaryUnmapped = ['sfp' => 0, 'pl' => 0];
        $conflicts = 0;
        $notes = [
            __('Provisional (Shakir Step 5): the statement lines and the mapping are waiting for approval by the accounts team. This is a preview: no journal is posted and the existing Balance Sheet and Profit & Loss do not use it.'),
            __('An account uses its manual mapping first, then the default rule with the lowest priority number (the longer code prefix wins within one priority). Two rules tied on different lines leave the account unmapped as a conflict.'),
            __('Contra accounts keep their own signed balance inside their line. Accounts with sub-accounts are not mapped.'),
        ];

        foreach (['sfp', 'pl'] as $statement) {
            $isPl = $statement === 'pl';
            $values = $isPl ? $movements : $balances;
            $prior = $isPl ? $priorMovements : $priorBalances;
            $rows[] = ['line' => __(IfrsLine::STATEMENTS[$statement]).($isPl ? ' ('.$from.' - '.$to.')' : ' ('.__('as of').' '.$to.')'), '_style' => 'header'];
            $section = null;
            $sectionTotal = $sectionPrior = 0.0;
            foreach ($lines->where('statement', $statement) as $line) {
                if ($section !== null && $line->section !== $section) {
                    $rows[] = ['line' => __('Total').' '.$section, 'amount' => round($sectionTotal, 2), 'prior' => round($sectionPrior, 2), '_style' => 'subtotal'];
                    $sectionTotal = $sectionPrior = 0.0;
                }
                $section = $line->section;
                $ids = array_keys(array_filter($mapped, fn ($lineId) => $lineId === $line->id));
                $sign = $line->presentation === 'credit' ? -1 : 1;
                $amount = round($sign * array_sum(array_map(fn ($id) => (float) ($values[$id] ?? 0), $ids)), 2);
                $priorAmount = round($sign * array_sum(array_map(fn ($id) => (float) ($prior[$id] ?? 0), $ids)), 2);
                $sectionTotal += $amount;
                $sectionPrior += $priorAmount;
                $byRule = count(array_filter($ids, fn ($id) => $resolved[$id]['source'] === 'rule'));
                $rows[] = [
                    'section' => $line->section, 'code' => $line->code, 'line' => $line->name, 'amount' => $amount, 'prior' => $priorAmount,
                    'accounts' => implode(', ', array_map(fn ($id) => $accounts[$id]['code'] ?? '', $ids)),
                    'source' => $ids ? ($byRule === 0 ? __('Manual') : ($byRule === count($ids) ? __('Rule') : __('Manual and rule'))) : null,
                    '_drill' => $ids ? ['amount' => DrillDown::ledger($ids, $isPl ? $from : null, $to, $sign)] : null,
                ];
            }
            if ($section !== null) {
                $rows[] = ['line' => __('Total').' '.$section, 'amount' => round($sectionTotal, 2), 'prior' => round($sectionPrior, 2), '_style' => 'subtotal'];
            }
            if (!$isPl) {
                // Income and expense accounts up to the end date: retained earnings and the profit not yet closed.
                $plIdsAll = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['pl'], true)));
                $rows[] = ['section' => __('Equity'), 'line' => __('Profit and loss to date (all income and expense accounts, not mapped)'),
                    'amount' => round(-array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), $plIdsAll)), 2),
                    'prior' => round(-array_sum(array_map(fn ($id) => (float) ($priorBalances[$id] ?? 0), $plIdsAll)), 2), '_style' => 'subtotal'];
            }

            $unmapped = array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES[$statement], true)
                && !isset($mapped[$a['id']]) && (abs((float) ($values[$a['id']] ?? 0)) >= 0.005 || abs((float) ($prior[$a['id']] ?? 0)) >= 0.005));
            $unmappedTotal = $unmappedPrior = 0.0;
            foreach ($unmapped as $account) {
                $value = round((float) ($values[$account['id']] ?? 0), 2);
                $priorValue = round((float) ($prior[$account['id']] ?? 0), 2);
                $unmappedTotal += $value;
                $unmappedPrior += $priorValue;
                $conflicts += $resolved[$account['id']]['source'] === 'conflict' ? 1 : 0;
                $rows[] = ['section' => __('Not mapped'), 'code' => $account['code'], 'line' => $account['name'], 'debit_credit' => $value, 'prior_debit_credit' => $priorValue,
                    'source' => self::sourceLabel($resolved[$account['id']]['source']),
                    '_style' => 'warning', '_drill' => ['debit_credit' => DrillDown::ledger([$account['id']], $isPl ? $from : null, $to)]];
            }
            $rows[] = ['line' => __('Accounts with figures not mapped'), 'count' => count($unmapped), 'debit_credit' => round($unmappedTotal, 2),
                'prior_debit_credit' => round($unmappedPrior, 2), '_style' => $unmapped ? 'warning' : 'total'];
            $summaryUnmapped[$statement] = count($unmapped);
        }

        // Checks against the ledger: every account is either in a line, in "profit and loss to date", or listed as not mapped.
        $sfpIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['sfp'], true)));
        $plIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['pl'], true)));
        $ledgerBalance = round(array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), array_merge($sfpIds, $plIds))), 2);
        $tbAll = round(array_sum(array_map(fn ($v) => (float) $v, $balances)), 2);
        $splitTotal = round(array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), array_filter($sfpIds, fn ($id) => isset($mapped[$id]))))
            + array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), array_filter($sfpIds, fn ($id) => !isset($mapped[$id]))))
            + array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), $plIds)), 2);
        $ledgerProfit = round($this->ledger->profit($from, $to), 2);
        $linesProfit = round(-array_sum(array_map(fn ($id) => (float) ($movements[$id] ?? 0), array_filter($plIds, fn ($id) => isset($mapped[$id])))), 2);
        $profitGap = round($ledgerProfit - $linesProfit, 2);
        $rows[] = ['line' => __('Checks'), '_style' => 'header'];
        $rows[] = ['line' => __('Ledger debits less credits as of the end date (0 when the trial balance balances)'), 'debit_credit' => $ledgerBalance, '_style' => abs($ledgerBalance) >= 0.01 ? 'warning' : 'total'];
        $rows[] = ['line' => __('Mapped lines, not mapped accounts and profit to date, less the trial balance (0 when nothing is dropped)'), 'debit_credit' => round($splitTotal - $tbAll, 2),
            '_style' => abs($splitTotal - $tbAll) >= 0.01 ? 'warning' : 'total'];
        $rows[] = ['line' => __('Profit per ledger less profit from mapped lines (the unmapped income and expense)'), 'amount' => $profitGap, '_style' => abs($profitGap) >= 0.01 ? 'warning' : 'total'];

        if ($lines->isEmpty()) {
            $notes[] = __('No statement lines yet. Add lines on the IFRS mapping page, or add the starter list there and change it.');
        }
        if ($conflicts > 0) {
            $notes[] = __(':count accounts match two rules of equal rank on different lines and are left unmapped. Change a rule priority or map them by hand.', ['count' => $conflicts]);
        }

        return [
            'columns' => [
                ['key' => 'section', 'label' => __('Section'), 'type' => 'text'],
                ['key' => 'code', 'label' => __('Code'), 'type' => 'text'],
                ['key' => 'line', 'label' => __('Line'), 'type' => 'text'],
                ['key' => 'accounts', 'label' => __('Accounts'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
                ['key' => 'prior', 'label' => __('Prior year'), 'type' => 'money'],
                ['key' => 'debit_credit', 'label' => __('Debit (+) / Credit (-)'), 'type' => 'money'],
                ['key' => 'prior_debit_credit', 'label' => __('Prior year Debit (+) / Credit (-)'), 'type' => 'money'],
                ['key' => 'count', 'label' => __('Count'), 'type' => 'number'],
                ['key' => 'source', 'label' => __('Mapped by'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Profit per ledger'), 'value' => $ledgerProfit, 'type' => 'money'],
                ['label' => __('Profit from mapped lines'), 'value' => $linesProfit, 'type' => 'money', 'warning' => abs($profitGap) >= 0.01],
                ['label' => __('Balance sheet accounts not mapped'), 'value' => $summaryUnmapped['sfp'], 'type' => 'number', 'warning' => $summaryUnmapped['sfp'] > 0],
                ['label' => __('Income and expense accounts not mapped'), 'value' => $summaryUnmapped['pl'], 'type' => 'number', 'warning' => $summaryUnmapped['pl'] > 0],
                ['label' => __('Rule conflicts'), 'value' => $conflicts, 'type' => 'number', 'warning' => $conflicts > 0],
            ],
            'notes' => $notes,
        ];
    }

    /**
     * E3 (#61): audit lead sheets for a period (normally a financial year). One sheet per statement line, plus one for
     * unmapped accounts. Per account: opening (balance sheet accounts: posted journals before the start; income and
     * expense accounts: zero), period debits and credits without the year-end closing journal, the year-end closing
     * journal as its own column, closing, and the same closing one year earlier. Amounts are debit (+) / credit (-).
     * Chart-of-accounts opening balances are never added to journal history; any that exist are shown in the checks.
     */
    public function leadSheets(array $filters): array
    {
        $company = creatorId();
        if (!self::enabled($company)) {
            return ['columns' => [['key' => 'account', 'label' => __('Account'), 'type' => 'text']], 'rows' => [], 'summary' => [],
                'notes' => [__('IFRS mapping is switched off for this company. A user with the right to manage IFRS mapping can switch it on on the IFRS mapping page.')]];
        }
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $priorFrom = Carbon::parse($from)->subYear()->toDateString();
        $priorTo = Carbon::parse($to)->subYear()->toDateString();
        $accounts = $this->ledger->accounts();
        $resolved = $this->resolve($company);
        $lines = IfrsLine::where('created_by', $company)->orderBy('statement')->orderBy('sort_order')->orderBy('code')->get();

        $journalNet = fn (?string $start, string $end) => DB::table('journal_entry_items as i')->join('journal_entries as je', 'je.id', '=', 'i.journal_entry_id')
            ->where('je.created_by', $company)->where('je.status', 'posted')->where('je.journal_date', '<=', $end)
            ->when($start, fn ($q) => $q->where('je.journal_date', '>=', $start))
            ->groupBy('i.account_id')->selectRaw('i.account_id, SUM(i.debit_amount) - SUM(i.credit_amount) as net')->pluck('net', 'i.account_id')->all();
        $opening = $journalNet(null, Carbon::parse($from)->subDay()->toDateString());
        $priorClosingSfp = $journalNet(null, $priorTo);
        $priorPl = $journalNet($priorFrom, $priorTo);
        $period = DB::table('journal_entry_items as i')->join('journal_entries as je', 'je.id', '=', 'i.journal_entry_id')
            ->where('je.created_by', $company)->where('je.status', 'posted')->whereBetween('je.journal_date', [$from, $to])
            ->groupBy('i.account_id')
            ->selectRaw("i.account_id,
                SUM(CASE WHEN je.reference_type = 'year_end_close' THEN 0 ELSE i.debit_amount END) as debit,
                SUM(CASE WHEN je.reference_type = 'year_end_close' THEN 0 ELSE i.credit_amount END) as credit,
                SUM(CASE WHEN je.reference_type = 'year_end_close' THEN i.debit_amount - i.credit_amount ELSE 0 END) as close")
            ->get()->keyBy('account_id');

        $sheet = function (array $ids) use ($accounts, $opening, $priorClosingSfp, $priorPl, $period, $from, $to): array {
            $rows = [];
            $total = ['opening' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'close' => 0.0, 'closing' => 0.0, 'prior' => 0.0];
            foreach ($ids as $id) {
                $isPl = in_array($accounts[$id]['category'], self::STATEMENT_CATEGORIES['pl'], true);
                $p = $period[$id] ?? null;
                $values = [
                    'opening' => $isPl ? 0.0 : round((float) ($opening[$id] ?? 0), 2),
                    'debit' => round((float) ($p->debit ?? 0), 2),
                    'credit' => round((float) ($p->credit ?? 0), 2),
                    'close' => round((float) ($p->close ?? 0), 2),
                    'prior' => round((float) (($isPl ? $priorPl : $priorClosingSfp)[$id] ?? 0), 2),
                ];
                $values['closing'] = round($values['opening'] + $values['debit'] - $values['credit'] + $values['close'], 2);
                if (!array_filter($values, fn ($v) => abs($v) >= 0.005)) {
                    continue;
                }
                foreach ($total as $key => $_) {
                    $total[$key] += $values[$key];
                }
                $rows[] = ['code' => $accounts[$id]['code'], 'account' => $accounts[$id]['name']] + $values + ['_drill' => [
                    'debit' => DrillDown::ledger([$id], $from, $to, 1, 'debit'),
                    'credit' => DrillDown::ledger([$id], $from, $to, 1, 'credit'),
                    'closing' => DrillDown::ledger([$id], $isPl ? $from : null, $to),
                ]];
            }

            return [$rows, array_map(fn ($v) => round($v, 2), $total)];
        };

        $rows = [];
        $mappedClosing = ['sfp' => 0.0, 'pl' => 0.0];
        $sheets = 0;
        foreach ($lines as $line) {
            $ids = array_keys(array_filter($resolved, fn ($r) => $r['line'] === $line->id));
            [$accountRows, $total] = $sheet($ids);
            $sign = $line->presentation === 'credit' ? -1 : 1;
            $rows[] = ['code' => $line->code, 'account' => $line->name.' ('.__(IfrsLine::STATEMENTS[$line->statement]).')', '_style' => 'header'];
            array_push($rows, ...$accountRows);
            $rows[] = ['account' => __('Lead sheet total'), 'count' => count($accountRows)] + $total + ['_style' => 'subtotal'];
            $rows[] = ['account' => __('Statement line amount (presentation sign)'), 'line_amount' => round($sign * $total['closing'], 2), '_style' => 'total'];
            $mappedClosing[$line->statement] += $total['closing'];
            $sheets++;
        }
        $unmappedIds = array_keys(array_filter($resolved, fn ($r) => $r['line'] === null));
        $isSfp = fn ($id) => in_array($accounts[$id]['category'], self::STATEMENT_CATEGORIES['sfp'], true);
        [$unmappedSfpRows, $unmappedSfpTotal] = $sheet(array_values(array_filter($unmappedIds, $isSfp)));
        [$unmappedPlRows, $unmappedPlTotal] = $sheet(array_values(array_filter($unmappedIds, fn ($id) => !$isSfp($id))));
        $unmappedRows = array_merge($unmappedSfpRows, $unmappedPlRows);
        $unmappedTotal = array_map(fn ($a, $b) => round($a + $b, 2), $unmappedSfpTotal, $unmappedPlTotal);
        $unmappedTotal = array_combine(array_keys($unmappedSfpTotal), $unmappedTotal);
        $rows[] = ['account' => __('Accounts not mapped'), '_style' => 'header'];
        foreach ($unmappedRows as $row) {
            $rows[] = $row + ['_style' => 'warning'];
        }
        $rows[] = ['account' => __('Lead sheet total'), 'count' => count($unmappedRows)] + $unmappedTotal + ['_style' => $unmappedRows ? 'warning' : 'subtotal'];

        // Checks: lead sheets against the ledger computed separately (balances as of the end date for balance sheet
        // accounts, period movement for income and expense accounts).
        $balances = $this->ledger->balancesAsOf($to);
        $movements = $this->ledger->movements($from, $to);
        $chartOpening = round(array_sum(array_map(fn ($a) => (float) $a['opening'], $accounts)), 2);
        $sfpIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['sfp'], true)));
        $plIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['pl'], true)));
        $sfpLedger = round(array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0) - (float) $accounts[$id]['opening'], $sfpIds)), 2);
        $plLedger = round(array_sum(array_map(fn ($id) => (float) ($movements[$id] ?? 0), $plIds)), 2);
        $sfpGap = round($mappedClosing['sfp'] + $unmappedSfpTotal['closing'] - $sfpLedger, 2);
        $plGap = round($mappedClosing['pl'] + $unmappedPlTotal['closing'] - $plLedger, 2);
        $rows[] = ['account' => __('Checks'), '_style' => 'header'];
        $rows[] = ['account' => __('Balance sheet lead sheets less ledger balances from journals (0 when they agree)'), 'closing' => $sfpGap, '_style' => abs($sfpGap) >= 0.01 ? 'warning' : 'total'];
        $rows[] = ['account' => __('Income and expense lead sheets less period movement (0 when they agree)'), 'closing' => $plGap, '_style' => abs($plGap) >= 0.01 ? 'warning' : 'total'];
        $rows[] = ['account' => __('Chart of accounts opening balances not in journals (not added to the lead sheets)'), 'closing' => $chartOpening, '_style' => abs($chartOpening) >= 0.01 ? 'warning' : 'total'];

        $notes = [
            __('Provisional (Shakir #61): built from the IFRS mapping, which is waiting for approval by the accounts team. Read-only: nothing is posted.'),
            __('Opening balances come from posted journals before the start date: balance sheet accounts open at their journal balance, income and expense accounts open at zero. Chart of accounts opening balances are never added on top.'),
            __('The year-end closing journal is shown in its own column and is not part of the period debits and credits.'),
        ];
        if (abs($chartOpening) >= 0.01) {
            $notes[] = __('Some accounts carry a chart of accounts opening balance that has no journal. The trial balance includes it; these lead sheets do not. Post an opening journal or check the figure.');
        }

        return [
            'columns' => [
                ['key' => 'code', 'label' => __('Code'), 'type' => 'text'],
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'opening', 'label' => __('Opening'), 'type' => 'money'],
                ['key' => 'debit', 'label' => __('Debits'), 'type' => 'money'],
                ['key' => 'credit', 'label' => __('Credits'), 'type' => 'money'],
                ['key' => 'close', 'label' => __('Year-end closing journal'), 'type' => 'money'],
                ['key' => 'closing', 'label' => __('Closing'), 'type' => 'money'],
                ['key' => 'prior', 'label' => __('Prior year closing'), 'type' => 'money'],
                ['key' => 'line_amount', 'label' => __('Statement line'), 'type' => 'money'],
                ['key' => 'count', 'label' => __('Accounts'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Lead sheets'), 'value' => $sheets, 'type' => 'number'],
                ['label' => __('Accounts not mapped with figures'), 'value' => count($unmappedRows), 'type' => 'number', 'warning' => count($unmappedRows) > 0],
                ['label' => __('Balance sheet difference to ledger'), 'value' => $sfpGap, 'type' => 'money', 'warning' => abs($sfpGap) >= 0.01],
                ['label' => __('Income and expense difference to ledger'), 'value' => $plGap, 'type' => 'money', 'warning' => abs($plGap) >= 0.01],
            ],
            'notes' => $notes,
        ];
    }
}
