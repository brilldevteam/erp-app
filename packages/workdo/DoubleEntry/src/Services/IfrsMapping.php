<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\DoubleEntry\Models\IfrsAccountMapping;
use Workdo\DoubleEntry\Models\IfrsLine;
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

    /**
     * The statements built from the mapping: financial position at the end date, profit or loss for the period.
     * Unmapped accounts with figures are listed, and two checks compare the result with the ledger.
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
        $accounts = $this->ledger->accounts();
        $balances = $this->ledger->balancesAsOf($to);
        $movements = $this->ledger->movements($from, $to);
        $lines = IfrsLine::where('created_by', $company)->orderBy('statement')->orderBy('sort_order')->orderBy('code')->get();
        $mapped = IfrsAccountMapping::where('created_by', $company)->pluck('ifrs_line_id', 'account_id')->map(fn ($v) => (int) $v)->all();
        $rows = [];
        $summaryUnmapped = ['sfp' => 0, 'pl' => 0];
        $notes = [
            __('Provisional (Shakir Step 5): the statement lines and the mapping are waiting for approval by the accounts team. This is a preview: no journal is posted and the existing Balance Sheet and Profit & Loss do not use it.'),
            __('Accounts are mapped by hand only. Nothing is mapped automatically.'),
        ];

        foreach (['sfp', 'pl'] as $statement) {
            $isPl = $statement === 'pl';
            $values = $isPl ? $movements : $balances;
            $rows[] = ['line' => __(IfrsLine::STATEMENTS[$statement]).($isPl ? ' ('.$from.' - '.$to.')' : ' ('.__('as of').' '.$to.')'), '_style' => 'header'];
            $section = null;
            $sectionTotal = 0.0;
            foreach ($lines->where('statement', $statement) as $line) {
                if ($section !== null && $line->section !== $section) {
                    $rows[] = ['line' => __('Total').' '.$section, 'amount' => round($sectionTotal, 2), '_style' => 'subtotal'];
                    $sectionTotal = 0.0;
                }
                $section = $line->section;
                $ids = array_keys(array_filter($mapped, fn ($lineId) => $lineId === $line->id));
                $sign = $line->presentation === 'credit' ? -1 : 1;
                $amount = round($sign * array_sum(array_map(fn ($id) => (float) ($values[$id] ?? 0), $ids)), 2);
                $sectionTotal += $amount;
                $rows[] = [
                    'section' => $line->section, 'code' => $line->code, 'line' => $line->name, 'amount' => $amount,
                    'accounts' => implode(', ', array_map(fn ($id) => $accounts[$id]['code'] ?? '', $ids)),
                    '_drill' => $ids ? ['amount' => DrillDown::ledger($ids, $isPl ? $from : null, $to, $sign)] : null,
                ];
            }
            if ($section !== null) {
                $rows[] = ['line' => __('Total').' '.$section, 'amount' => round($sectionTotal, 2), '_style' => 'subtotal'];
            }
            if (!$isPl) {
                // Income and expense accounts up to the end date: retained earnings and the profit not yet closed.
                $retained = round(-array_sum(array_map(fn ($a) => (float) ($balances[$a['id']] ?? 0),
                    array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['pl'], true)))), 2);
                $rows[] = ['section' => __('Equity'), 'line' => __('Profit and loss to date (all income and expense accounts, not mapped)'), 'amount' => $retained, '_style' => 'subtotal'];
            }

            $unmapped = array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES[$statement], true)
                && !isset($mapped[$a['id']]) && abs((float) ($values[$a['id']] ?? 0)) >= 0.005);
            $unmappedTotal = 0.0;
            foreach ($unmapped as $account) {
                $value = round((float) $values[$account['id']], 2);
                $unmappedTotal += $value;
                $rows[] = ['section' => __('Not mapped'), 'code' => $account['code'], 'line' => $account['name'], 'debit_credit' => $value,
                    '_style' => 'warning', '_drill' => ['debit_credit' => DrillDown::ledger([$account['id']], $isPl ? $from : null, $to)]];
            }
            $rows[] = ['line' => __('Accounts with figures not mapped'), 'count' => count($unmapped), 'debit_credit' => round($unmappedTotal, 2), '_style' => $unmapped ? 'warning' : 'total'];
            $summaryUnmapped[$statement] = count($unmapped);
        }

        // Checks against the ledger: every account is either in a line, in "profit and loss to date", or listed as not mapped.
        $sfpIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['sfp'], true)));
        $plIds = array_keys(array_filter($accounts, fn ($a) => in_array($a['category'], self::STATEMENT_CATEGORIES['pl'], true)));
        $ledgerBalance = round(array_sum(array_map(fn ($id) => (float) ($balances[$id] ?? 0), array_merge($sfpIds, $plIds))), 2);
        $ledgerProfit = round($this->ledger->profit($from, $to), 2);
        $linesProfit = round(-array_sum(array_map(fn ($id) => (float) ($movements[$id] ?? 0), array_filter($plIds, fn ($id) => isset($mapped[$id])))), 2);
        $profitGap = round($ledgerProfit - $linesProfit, 2);
        $rows[] = ['line' => __('Checks'), '_style' => 'header'];
        $rows[] = ['line' => __('Ledger debits less credits as of the end date (0 when the trial balance balances)'), 'debit_credit' => $ledgerBalance, '_style' => abs($ledgerBalance) >= 0.01 ? 'warning' : 'total'];
        $rows[] = ['line' => __('Profit per ledger less profit from mapped lines (the unmapped income and expense)'), 'amount' => $profitGap, '_style' => abs($profitGap) >= 0.01 ? 'warning' : 'total'];

        if ($lines->isEmpty()) {
            $notes[] = __('No statement lines yet. Add lines on the IFRS mapping page, or add the starter list there and change it.');
        }

        return [
            'columns' => [
                ['key' => 'section', 'label' => __('Section'), 'type' => 'text'],
                ['key' => 'code', 'label' => __('Code'), 'type' => 'text'],
                ['key' => 'line', 'label' => __('Line'), 'type' => 'text'],
                ['key' => 'accounts', 'label' => __('Accounts'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
                ['key' => 'debit_credit', 'label' => __('Debit (+) / Credit (-)'), 'type' => 'money'],
                ['key' => 'count', 'label' => __('Count'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Profit per ledger'), 'value' => $ledgerProfit, 'type' => 'money'],
                ['label' => __('Profit from mapped lines'), 'value' => $linesProfit, 'type' => 'money', 'warning' => abs($profitGap) >= 0.01],
                ['label' => __('Balance sheet accounts not mapped'), 'value' => $summaryUnmapped['sfp'], 'type' => 'number', 'warning' => $summaryUnmapped['sfp'] > 0],
                ['label' => __('Income and expense accounts not mapped'), 'value' => $summaryUnmapped['pl'], 'type' => 'number', 'warning' => $summaryUnmapped['pl'] > 0],
            ],
            'notes' => $notes,
        ];
    }
}
