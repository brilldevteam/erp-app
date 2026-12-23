<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use App\Models\PurchaseInvoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Shakir Part C stage C3 (PROVISIONAL): bill lines that do not match their purchase order and goods receipts.
 * Read-only; draft and posted bills dated in the period. Empty unless goods receipts are switched on.
 */
class ThreeWayMatchExceptions
{
    public function report(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'bill', 'label' => __('Bill'), 'type' => 'text'],
            ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
            ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
            ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
            ['key' => 'po', 'label' => __('Purchase Order'), 'type' => 'text'],
            ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
            ['key' => 'ordered', 'label' => __('Ordered'), 'type' => 'number'],
            ['key' => 'received', 'label' => __('Received'), 'type' => 'number'],
            ['key' => 'billed_to_date', 'label' => __('Billed to date'), 'type' => 'number'],
            ['key' => 'order_price', 'label' => __('Order price'), 'type' => 'number'],
            ['key' => 'bill_price', 'label' => __('Bill price'), 'type' => 'number'],
            ['key' => 'result', 'label' => __('Result'), 'type' => 'text'],
        ];
        $class = \Workdo\PurchaseOrder\Services\ThreeWayMatch::class;
        if (!class_exists($class) || !$class::active($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Goods receipts are switched off for this company, so bills are not matched to receipts.')]];
        }

        // Bills linked to an order, by line or only by the order link (lines can lose their link when a draft is edited).
        $billIds = DB::table('purchase_order_invoice_links as l')->join('purchase_invoices as b', 'b.id', '=', 'l.purchase_invoice_id')
            ->where('b.created_by', $company)->whereBetween('b.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->distinct()->pluck('b.id');
        $bills = PurchaseInvoice::with('vendor:id,name')->whereIn('id', $billIds)->orderBy('invoice_date')->orderBy('id')->get();
        $matcher = app($class);
        $canOpen = Route::has('purchase-invoices.show') && Auth::user()->can('view-purchase-invoices');
        $rows = [];
        $checked = 0;
        $byState = [];
        foreach ($bills as $bill) {
            foreach ($matcher->lines($bill) as $line) {
                $checked++;
                if ($line['states'] === ['matched']) {
                    continue;
                }
                foreach ($line['states'] as $state) {
                    $byState[$state] = ($byState[$state] ?? 0) + 1;
                }
                $rows[] = [
                    'bill' => $bill->invoice_number, 'date' => $bill->invoice_date?->toDateString(), 'status' => __(ucfirst(str_replace('_', ' ', $bill->status))),
                    'vendor' => $bill->vendor?->name ?? '', 'po' => $line['po'], 'item' => $line['item'],
                    'ordered' => $line['ordered'], 'received' => $line['received'], 'billed_to_date' => $line['billed_to_date'],
                    'order_price' => $line['order_price'], 'bill_price' => $line['bill_price'],
                    'result' => implode(', ', array_map(fn ($state) => __($class::STATES[$state]), $line['states'])),
                    '_style' => 'warning',
                    '_link' => $canOpen ? ['bill' => route('purchase-invoices.show', $bill->id)] : [],
                ];
            }
        }

        $tolerance = $class::tolerances($company);
        $summary = [
            ['label' => __('Order bill lines checked'), 'value' => $checked, 'type' => 'number'],
            ['label' => __('Lines with an exception'), 'value' => count($rows), 'type' => 'number', 'warning' => $rows !== []],
        ];
        foreach ($byState as $state => $count) {
            $summary[] = ['label' => __($class::STATES[$state]), 'value' => $count, 'type' => 'number'];
        }
        $notes = [
            __('Provisional (Shakir Part C): the three-way match rules are waiting for approval by the accounts team.'),
            __('Quantity tolerance :qty%, price tolerance :price% (set in Goods receipt settings).', ['qty' => $tolerance['qty'], 'price' => $tolerance['price']]),
            $class::blocking($company)
                ? __('Blocking is on: a bill with an exception posts only with an override and a reason.')
                : __('Blocking is off: exceptions are warnings only and do not stop posting.'),
            __('Received counts received goods receipts less their returns. Billed to date counts every bill linked to the order line, drafts included.'),
        ];
        if ($checked === 0) {
            $notes[] = __('No bill in this period is linked to purchase order lines, so there was nothing to match.');
        } elseif ($rows === []) {
            $notes[] = __('Every linked bill line in this period matches its order and receipts.');
        }

        return ['columns' => $columns, 'rows' => $rows, 'summary' => $summary, 'notes' => $notes];
    }
}
