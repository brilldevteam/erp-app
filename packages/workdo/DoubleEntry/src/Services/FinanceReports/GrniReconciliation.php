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
            ['key' => 'received', 'label' => __('Received (valued)'), 'type' => 'number'],
            ['key' => 'billed', 'label' => __('Billed against receipts'), 'type' => 'number'],
            ['key' => 'open_qty', 'label' => __('Received not billed'), 'type' => 'number'],
            ['key' => 'open_value', 'label' => __('GRNI value'), 'type' => 'money'],
        ];
        $grniClass = \Workdo\PurchaseOrder\Services\GrniPosting::class;
        if (!class_exists($grniClass) || !DB::getSchemaBuilder()->hasTable('goods_receipt_bill_matches')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Goods receipts are not installed.')]];
        }

        $received = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.created_by', $company)->where('gr.status', 'received')->where('gr.posting_mode', 'posted')
            ->groupBy('gri.purchase_order_item_id')
            ->selectRaw("gri.purchase_order_item_id as id, SUM(CASE WHEN gr.type = 'return' THEN -gri.valued_quantity ELSE gri.valued_quantity END) as qty, SUM(CASE WHEN gr.type = 'return' THEN -gri.value ELSE gri.value END) as amount")
            ->get()->keyBy('id');
        $billed = DB::table('goods_receipt_bill_matches')->where('created_by', $company)->where('status', 'active')
            ->groupBy('purchase_order_item_id')->selectRaw('purchase_order_item_id as id, SUM(quantity) as qty, SUM(grni_amount) as amount')
            ->get()->keyBy('id');
        $ids = $received->keys()->merge($billed->keys())->unique()->all();
        $lines = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->leftJoin('users as v', 'v.id', '=', 'o.vendor_id')->whereIn('i.id', $ids ?: [0])->where('o.created_by', $company)
            ->orderBy('o.purchase_order_number')->orderBy('i.line_order')
            ->get(['i.id', 'i.item_name', 'o.id as order_id', 'o.purchase_order_number', 'v.name as vendor']);

        $canOpen = Route::has('purchase-orders.show') && Auth::user()->can('manage-purchase-orders');
        $rows = [];
        $total = ['qty' => 0.0, 'value' => 0.0];
        foreach ($lines as $line) {
            $openQty = round((float) ($received[$line->id]->qty ?? 0) - (float) ($billed[$line->id]->qty ?? 0), 4);
            $openValue = round((float) ($received[$line->id]->amount ?? 0) - (float) ($billed[$line->id]->amount ?? 0), 2);
            if (abs($openQty) < 0.00001 && abs($openValue) < 0.005 && empty($filters['show_cleared'])) {
                continue;
            }
            $total['qty'] += $openQty;
            $total['value'] += $openValue;
            $rows[] = [
                'po' => $line->purchase_order_number, 'vendor' => $line->vendor ?? '', 'item' => $line->item_name,
                'received' => round((float) ($received[$line->id]->qty ?? 0), 4), 'billed' => round((float) ($billed[$line->id]->qty ?? 0), 4),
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
            __('Received (valued) counts only stock items received while GRNI posting was on, less their returns. Goods a bill stocked before they were received are not in GRNI.'),
        ];
        if ($grniClass::inventoryDiffers($company)) {
            $notes[] = __('Warning: goods receipts debit a different inventory account than bills do, so inventory is split across two accounts.');
        }
        $summary = [['label' => __('GRNI subledger (received not billed)'), 'value' => round($total['value'], 2), 'type' => 'money']];
        if ($account) {
            $gl = round((float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
                ->where('j.created_by', $company)->where('j.status', 'posted')->where('i.account_id', $account->id)
                ->sum(DB::raw('i.credit_amount - i.debit_amount')), 2);
            $difference = round($gl - $total['value'], 2);
            $summary[] = ['label' => __('GL balance: :account', ['account' => $account->account_code.' - '.$account->account_name]), 'value' => $gl, 'type' => 'money'];
            $summary[] = ['label' => __('Difference'), 'value' => $difference, 'type' => 'money', 'warning' => abs($difference) >= 0.01];
            if (abs($difference) >= 0.01) {
                $notes[] = __('The GL balance differs from the subledger: look for manual journals to the GRNI account or receipts posted before the account was changed.');
            }
        } else {
            $notes[] = __('No GRNI account is set in Goods receipt settings, so there is no GL balance to compare.');
        }

        return ['columns' => $columns, 'rows' => $rows, 'summary' => $summary, 'notes' => $notes];
    }
}
