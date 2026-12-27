<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;

/**
 * Shakir Part C stage C5 (PROVISIONAL): one read-only check of stock, GRNI and their GL accounts.
 * It reuses the Inventory to GL and GRNI reconciliations, so the three reports always agree, and adds
 * the known causes of a difference and a check that every stock change of a goods receipt has its
 * Stock Movements history row. Nothing is posted or changed.
 */
class StockGrniGlReconciliation
{
    public function __construct(private LedgerHelper $ledger, private AssetInventoryReports $inventory, private GrniReconciliation $grni)
    {
    }

    public function report(array $filters): array
    {
        $company = creatorId();
        $today = now()->toDateString();
        $balances = $this->ledger->balancesAsOf($today);
        $rows = [];
        $notes = [
            __('Provisional (Shakir Part C): the GRNI and stock count rules are waiting for approval by the accounts team.'),
            __('Stock value is quantity on hand x unit cost, as in Inventory to GL Reconciliation (latest stock cost, else purchase price). It is an estimate, not a costing method.'),
        ];

        // 1. Inventory: stock value against every account stock is posted to.
        $stockValue = (float) ($this->inventory->inventoryReconciliation([])['summary'][0]['value'] ?? 0);
        $accountIds = $this->inventoryAccountIds($company);
        $accounts = DB::table('chart_of_accounts')->where('created_by', $company)->whereIn('id', $accountIds ?: [0])
            ->orderBy('account_code')->get(['id', 'account_code', 'account_name']);
        $inventoryGl = 0.0;
        foreach ($accounts as $account) {
            $inventoryGl += (float) ($balances[$account->id] ?? 0);
        }
        $inventoryGl = round($inventoryGl, 2);
        $inventoryDifference = round($stockValue - $inventoryGl, 2);
        $rows[] = [
            'check' => __('Inventory: stock value against GL'), 'subledger' => round($stockValue, 2), 'gl' => $inventoryGl,
            'difference' => $inventoryDifference, 'detail' => $accounts->map(fn ($a) => $a->account_code.' - '.$a->account_name)->implode(', ') ?: __('No inventory account found'),
            '_style' => abs($inventoryDifference) >= 0.01 ? 'warning' : null,
            '_drill' => $accounts->isNotEmpty() ? ['gl' => DrillDown::ledger($accounts->pluck('id')->all(), null, $today)] : null,
        ];
        if ($accounts->count() > 1) {
            $notes[] = __('Stock is posted to more than one inventory account (bills, goods receipts or stock counts use different accounts). Their balances are added together here.');
        }

        // Known cause: adjustments that change the stock and post no journal (entered by hand, or a stock
        // count approved while count posting was off).
        $counts = DB::getSchemaBuilder()->hasTable('stock_counts');
        $manual = DB::table('stock_movements as m')->where('m.created_by', $company)->where('m.movement_type', 'adjustment')
            ->when($counts, fn ($q) => $q->leftJoin('stock_counts as c', function ($join) {
                $join->on('c.id', '=', 'm.reference_id')->whereIn('m.reference_type', ['stock_count', 'stock_count_reversal']);
            }))
            ->where(fn ($q) => $q->whereNull('m.reference_type')
                ->when($counts, fn ($q) => $q->orWhere(fn ($x) => $x->whereIn('m.reference_type', ['stock_count', 'stock_count_reversal'])->whereNull('c.journal_entry_id'))));
        $manualValue = round((float) (clone $manual)->where('m.unit_cost', '>', 0)->sum(DB::raw('m.quantity * m.unit_cost')), 2);
        $manualUnknown = (int) (clone $manual)->where(fn ($q) => $q->whereNull('m.unit_cost')->orWhere('m.unit_cost', '<=', 0))->count();
        $rows[] = [
            'check' => __('Known cause: stock adjustments with no journal'), 'difference' => $manualValue,
            'detail' => $manualUnknown ? __(':count adjustment(s) have no unit cost; their value is Unknown and is not included.', ['count' => $manualUnknown]) : '',
            '_style' => $manualUnknown ? 'warning' : null,
        ];
        // Finance phase 2 D1a: goods received but not billed are in stock but reach the inventory account only with
        // the bill (or the month-end accrual), so the open GRNI value less any accrual still in the ledger is a known cause.
        $grni = $this->grni->report([]);
        $grniSummary = collect($grni['summary'] ?? []);
        $grniOpen = round((float) ($grniSummary[0]['value'] ?? 0), 2);
        $grniGl = $grniSummary->count() >= 2 ? round((float) $grniSummary[1]['value'], 2) : 0.0;
        $notBilled = round($grniOpen - $grniGl, 2);
        $rows[] = [
            'check' => __('Known cause: goods received, not yet billed'), 'difference' => $notBilled,
            'detail' => __('Received stock not yet on a posted bill, at the order price, less any month-end accrual still in the ledger.'),
        ];
        $unexplained = round($inventoryDifference - $manualValue - $notBilled, 2);
        $rows[] = [
            'check' => __('Not explained by the causes above'), 'difference' => $unexplained,
            'detail' => abs($unexplained) >= 0.01 ? __('Check stock cost changes, journals posted to inventory by hand, and stock changed by other documents.') : '',
            '_style' => abs($unexplained) >= 0.01 ? 'warning' : 'total',
        ];

        // 2. GRNI: subledger against the GRNI account (same figures as the GRNI Reconciliation report).
        if ($grniSummary->count() >= 2) {
            $rows[] = [
                'check' => __('GRNI: received not billed against GL'), 'subledger' => $grniOpen, 'gl' => $grniGl,
                'detail' => $grniSummary[1]['label'].'. '.__('The ledger holds GRNI only from month-end accruals, so the two are not expected to match during the month.'),
                '_drill' => ($id = $this->grniAccountId($company)) ? ['gl' => DrillDown::ledger([$id], null, $today, -1)] : null,
            ];
        } else {
            $rows[] = ['check' => __('GRNI: received not billed against GL'), 'subledger' => (float) ($grniSummary[0]['value'] ?? 0), 'detail' => __('No GRNI account is set, so there is no GL balance to compare.')];
        }

        // 3. History: every receipt line that moved stock has its Stock Movements row.
        $missing = $this->receiptsWithoutHistory($company);
        $rows[] = [
            'check' => __('Goods receipt lines that moved stock with no Stock Movements row'), 'count' => count($missing),
            'detail' => $missing ? implode(', ', array_slice($missing, 0, 20)).(count($missing) > 20 ? ' ...' : '') : '',
            '_style' => $missing ? 'warning' : null,
        ];
        if ($missing) {
            $notes[] = __('Receipts posted before stock movement history was added (stage C5) have no history rows. Their stock change is correct; only the history line is missing.');
        }
        $notes[] = __('A bill that is posted before its goods are received adds the stock itself. Bills write no Stock Movements row, so that stock change appears only on the bill.');

        return [
            'columns' => [
                ['key' => 'check', 'label' => __('Check'), 'type' => 'text'],
                ['key' => 'subledger', 'label' => __('Subledger'), 'type' => 'money'],
                ['key' => 'gl', 'label' => __('GL'), 'type' => 'money'],
                ['key' => 'difference', 'label' => __('Difference'), 'type' => 'money'],
                ['key' => 'count', 'label' => __('Count'), 'type' => 'number'],
                ['key' => 'detail', 'label' => __('Detail'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Inventory difference'), 'value' => $inventoryDifference, 'type' => 'money', 'warning' => abs($inventoryDifference) >= 0.01],
                ['label' => __('Inventory difference not explained'), 'value' => $unexplained, 'type' => 'money', 'warning' => abs($unexplained) >= 0.01],
                ['label' => __('GRNI received not billed'), 'value' => $grniOpen, 'type' => 'money'],
                ['label' => __('Receipt lines missing history'), 'value' => count($missing), 'type' => 'number', 'warning' => $missing !== []],
            ],
            'notes' => $notes,
        ];
    }

    /** The 1200 account bills use, plus the inventory accounts set for goods receipts and stock counts. */
    private function inventoryAccountIds(int $company): array
    {
        $ids = [];
        if ($bill = $this->ledger->accountByCode(AssetInventoryReports::INVENTORY_CODE)) {
            $ids[] = (int) $bill['id'];
        }
        foreach (['grni_inventory_account_id', 'stock_count_inventory_account_id'] as $key) {
            if ($id = (int) company_setting($key, $company)) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function grniAccountId(int $company): ?int
    {
        $id = (int) company_setting('grni_account_id', $company);

        return $id && DB::table('chart_of_accounts')->where('created_by', $company)->where('id', $id)->exists() ? $id : null;
    }

    /** "GR-... (item)" for each valued receipt line whose stock change has no history row. */
    private function receiptsWithoutHistory(int $company): array
    {
        if (!DB::getSchemaBuilder()->hasTable('goods_receipt_items')) {
            return [];
        }

        return DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.created_by', $company)->where('gr.stock_moved', true)->where('gri.valued_quantity', '>', 0)
            ->whereNotExists(fn ($q) => $q->from('stock_movements as m')->whereColumn('m.reference_id', 'gr.id')
                ->where('m.reference_type', 'goods_receipt')->whereColumn('m.product_id', 'gri.product_id')->where('m.created_by', $company))
            ->orderBy('gr.receipt_number')
            ->get(['gr.receipt_number', 'gri.item_name'])
            ->map(fn ($r) => $r->receipt_number.' ('.$r->item_name.')')->all();
    }
}
