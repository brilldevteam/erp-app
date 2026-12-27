<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Shakir Part C stage C2 (PROVISIONAL): goods received not invoiced, by order line, against the GRNI account.
 * Read-only. The subledger is the valued receipts less valued returns less what posted bills cleared.
 */
class GrniReconciliation
{
    public function report(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'po', 'label' => __('Purchase Order'), 'type' => 'text'],
            ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
            ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
            ['key' => 'received', 'label' => __('Received'), 'type' => 'number'],
            ['key' => 'billed', 'label' => __('Billed against receipts'), 'type' => 'number'],
            ['key' => 'open_qty', 'label' => __('Received not billed'), 'type' => 'number'],
            ['key' => 'open_value', 'label' => __('GRNI value'), 'type' => 'money'],
        ];
        $grniClass = \Workdo\PurchaseOrder\Services\GrniPosting::class;
        if (!class_exists($grniClass) || !DB::getSchemaBuilder()->hasTable('goods_receipt_bill_matches')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Goods receipts are not installed.')]];
        }

        // Finance phase 2 D1a: receipts move stock only. Open = received (stock moved, net of returns) less billed,
        // valued at the receipt cost (order net price x order rate), per receipt line.
        $ids = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.created_by', $company)->where('gr.status', 'received')->where('gr.stock_moved', true)
            ->distinct()->pluck('gri.purchase_order_item_id')->map(fn ($id) => (int) $id)->all();
        $grni = app($grniClass);
        $open = $grni->openByLine($ids);
        $receivedQty = $grni->receivedByLine($ids);
        $lines = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->leftJoin('users as v', 'v.id', '=', 'o.vendor_id')->whereIn('i.id', $ids ?: [0])->where('o.created_by', $company)
            ->orderBy('o.purchase_order_number')->orderBy('i.line_order')
            ->get(['i.id', 'i.item_name', 'o.id as order_id', 'o.purchase_order_number', 'v.name as vendor']);

        $canOpen = Route::has('purchase-orders.show') && Auth::user()->can('manage-purchase-orders');
        $rows = [];
        $total = ['qty' => 0.0, 'value' => 0.0];
        foreach ($lines as $line) {
            $received = round((float) ($receivedQty[$line->id] ?? 0), 4);
            $openQty = round((float) ($open[$line->id]['quantity'] ?? 0), 4);
            $openValue = round((float) ($open[$line->id]['value'] ?? 0), 2);
            if (abs($openQty) < 0.00001 && abs($openValue) < 0.005 && empty($filters['show_cleared'])) {
                continue;
            }
            $total['qty'] += $openQty;
            $total['value'] += $openValue;
            $rows[] = [
                'po' => $line->purchase_order_number, 'vendor' => $line->vendor ?? '', 'item' => $line->item_name,
                'received' => $received, 'billed' => round($received - $openQty, 4),
                'open_qty' => $openQty, 'open_value' => $openValue,
                '_link' => $canOpen ? ['po' => route('purchase-orders.show', $line->order_id)] : [],
            ];
        }
        if ($rows) {
            $rows[] = ['item' => __('Total'), 'open_qty' => round($total['qty'], 4), 'open_value' => round($total['value'], 2), '_style' => 'total'];
        }

        $accountId = company_setting($grniClass::GRNI_ACCOUNT, $company);
        $account = $accountId ? DB::table('chart_of_accounts')->where('created_by', $company)->where('id', $accountId)->first(['id', 'account_code', 'account_name']) : null;
        $notes = [
            __('Provisional (Shakir Part C): the GRNI rules are waiting for approval by the accounts team.'),
            __('Receipts move stock only and post no journal; the bill posts the value. GRNI value is the received quantity not yet billed, at the order price and rate.'),
        ];
        if ($grniClass::inventoryDiffers($company)) {
            $notes[] = __('Warning: goods receipts debit a different inventory account than bills do, so inventory is split across two accounts.');
        }
        $summary = [['label' => __('GRNI subledger (received not billed)'), 'value' => round($total['value'], 2), 'type' => 'money']];
        if ($account) {
            $gl = round((float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
                ->where('j.created_by', $company)->where('j.status', 'posted')->where('i.account_id', $account->id)
                ->sum(DB::raw('i.credit_amount - i.debit_amount')), 2);
            // Shown, not compared: the ledger holds GRNI only from month-end accruals (and older receipt journals).
            $summary[] = ['label' => __('GL balance: :account', ['account' => $account->account_code.' - '.$account->account_name]), 'value' => $gl, 'type' => 'money'];
            $notes[] = __('The GL balance holds only month-end GRNI accruals and older receipt journals, so it is not expected to equal the subledger during the month.');
        } else {
            $notes[] = __('No GRNI account is set in Goods receipt settings, so there is no GL balance to compare.');
        }

        // D1c: posted month-end accrual runs; each is reversed on day 1 of the next month.
        if (\Illuminate\Support\Facades\Schema::hasTable('grni_accrual_runs')) {
            $runs = DB::table('grni_accrual_runs')->where('company_id', $company)->where('status', 'posted')->orderByDesc('period_end')->limit(3)->get(['period_end', 'reversal_date', 'total']);
            foreach ($runs as $run) {
                $summary[] = ['label' => __('GRNI accrual :date (reversed :reversal)', ['date' => $run->period_end, 'reversal' => $run->reversal_date]), 'value' => round((float) $run->total, 2), 'type' => 'money'];
            }
        }
        return ['columns' => $columns, 'rows' => $rows, 'summary' => $summary, 'notes' => $notes];
    }
}
