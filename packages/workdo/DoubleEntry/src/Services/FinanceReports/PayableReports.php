<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;

class PayableReports
{
    private const OPEN_BILL_STATUSES = ['posted', 'partial', 'overdue'];
    private const OPEN_NOTE_STATUSES = ['approved', 'partial'];

    public function __construct(private LedgerHelper $ledger, private PartyNames $parties)
    {
    }

    /**
     * Open bills per vendor, less unapplied debit notes and unallocated payments, against the
     * balance of the Accounts Payable control account (2000) in the books.
     */
    public function reconciliation(array $filters): array
    {
        $bills = DB::table('purchase_invoices')
            ->where('created_by', creatorId())
            ->whereIn('status', self::OPEN_BILL_STATUSES)
            ->groupBy('vendor_id')
            ->selectRaw('vendor_id, COUNT(*) as bills, SUM(balance_amount) as balance')
            ->get()->keyBy('vendor_id');

        $notes = DB::table('debit_notes')
            ->where('created_by', creatorId())
            ->whereIn('status', self::OPEN_NOTE_STATUSES)
            ->groupBy('vendor_id')
            ->selectRaw('vendor_id, SUM(balance_amount) as balance')
            ->pluck('balance', 'vendor_id');

        $unallocated = DB::table('vendor_payments as p')
            ->leftJoin(DB::raw('(SELECT payment_id, SUM(allocated_amount) as allocated FROM vendor_payment_allocations GROUP BY payment_id) a'), 'a.payment_id', '=', 'p.id')
            ->where('p.created_by', creatorId())
            ->where('p.status', 'cleared')
            ->groupBy('p.vendor_id')
            ->selectRaw('p.vendor_id, SUM(p.payment_amount - COALESCE(a.allocated, 0)) as unallocated')
            ->pluck('unallocated', 'p.vendor_id');

        $vendorIds = collect($bills->keys())->merge($notes->keys())->merge($unallocated->keys())->unique()->all();
        $names = $this->parties->vendors($vendorIds);

        $rows = [];
        $sum = ['bills' => 0, 'balance' => 0.0, 'notes' => 0.0, 'unallocated' => 0.0, 'net' => 0.0];
        foreach ($vendorIds as $vendorId) {
            $balance = (float) ($bills[$vendorId]->balance ?? 0);
            $note = (float) ($notes[$vendorId] ?? 0);
            $open = max((float) ($unallocated[$vendorId] ?? 0), 0);
            $net = $balance - $note - $open;
            if (abs($balance) + abs($note) + abs($open) < 0.005) {
                continue;
            }
            $line = [
                'vendor' => $names[$vendorId] ?? __('Vendor').' #'.$vendorId,
                'bills' => (int) ($bills[$vendorId]->bills ?? 0),
                'balance' => round($balance, 2),
                'notes' => round($note, 2),
                'unallocated' => round($open, 2),
                'net' => round($net, 2),
            ];
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['net'] <=> $a['net']);
        $rows[] = ['vendor' => __('Total')] + array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sum) + ['_style' => 'total'];

        $control = $this->ledger->accountByCode(LedgerHelper::AP_CONTROL_CODE);
        $glBalance = $control ? round(-($this->ledger->balancesAsOf(now()->toDateString())[$control['id']] ?? 0), 2) : 0.0;
        $difference = round($sum['net'] - $glBalance, 2);

        return [
            'columns' => [
                ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
                ['key' => 'bills', 'label' => __('Open Bills'), 'type' => 'number'],
                ['key' => 'balance', 'label' => __('Bills Balance'), 'type' => 'money'],
                ['key' => 'notes', 'label' => __('Unapplied Debit Notes'), 'type' => 'money'],
                ['key' => 'unallocated', 'label' => __('Unallocated Payments'), 'type' => 'money'],
                ['key' => 'net', 'label' => __('Net Payable'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Subledger (Vendors)'), 'value' => round($sum['net'], 2), 'type' => 'money'],
                ['label' => $control ? __('GL').' '.$control['label'] : __('GL Accounts Payable (not found)'), 'value' => $glBalance, 'type' => 'money'],
                ['label' => __('Difference'), 'value' => $difference, 'type' => 'money', 'warning' => abs($difference) >= 0.01],
            ],
            'notes' => [
                __('Open bills = posted, partly paid or overdue bills. Drafts are not in the books yet.'),
                __('A difference usually means a journal was posted to Accounts Payable by hand, or opening balances were entered differently.'),
            ],
        ];
    }

    public function paymentsMade(array $filters): array
    {
        $payments = DB::table('vendor_payments as p')
            ->leftJoin('bank_accounts as b', 'b.id', '=', 'p.bank_account_id')
            ->where('p.created_by', creatorId())
            ->whereBetween('p.payment_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('p.payment_date')->orderBy('p.id')
            ->get(['p.payment_number', 'p.payment_date', 'p.vendor_id', 'p.reference_number', 'p.payment_amount', 'p.status', 'b.account_name', 'b.bank_name']);

        $names = $this->parties->vendors($payments->pluck('vendor_id')->all());
        $rows = [];
        $total = 0.0;
        foreach ($payments as $payment) {
            $rows[] = [
                'date' => substr((string) $payment->payment_date, 0, 10),
                'number' => $payment->payment_number,
                'vendor' => $names[$payment->vendor_id] ?? '',
                'bank' => trim(($payment->bank_name ? $payment->bank_name.' - ' : '').($payment->account_name ?? '')),
                'reference' => $payment->reference_number,
                'status' => ucfirst((string) $payment->status),
                'amount' => round((float) $payment->payment_amount, 2),
            ];
            $total += (float) $payment->payment_amount;
        }
        $rows[] = ['date' => __('Total'), 'amount' => round($total, 2), '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Payment #'), 'type' => 'text'],
                ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
                ['key' => 'bank', 'label' => __('Paid From'), 'type' => 'text'],
                ['key' => 'reference', 'label' => __('Reference'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Payments'), 'value' => $payments->count(), 'type' => 'number'],
                ['label' => __('Total Paid'), 'value' => round($total, 2), 'type' => 'money'],
            ],
        ];
    }

    /** Purchase orders that are approved or issued but not fully billed (commitments). */
    public function openPurchaseOrders(array $filters): array
    {
        $orders = DB::table('purchase_orders as po')
            ->leftJoin(DB::raw('(SELECT l.purchase_order_id, SUM(pi.total_amount) as billed FROM purchase_order_invoice_links l JOIN purchase_invoices pi ON pi.id = l.purchase_invoice_id GROUP BY l.purchase_order_id) b'), 'b.purchase_order_id', '=', 'po.id')
            ->where('po.created_by', creatorId())
            ->whereNotIn('po.order_status', ['cancelled', 'closed', 'draft', 'rejected'])
            ->where(fn ($q) => $q->whereNull('po.billing_status')->orWhere('po.billing_status', '!=', 'billed'))
            ->orderBy('po.order_date')
            ->get(['po.purchase_order_number', 'po.order_date', 'po.expected_delivery_date', 'po.vendor_id', 'po.order_status', 'po.billing_status', 'po.total_amount', 'b.billed']);

        $names = $this->parties->vendors($orders->pluck('vendor_id')->all());
        $rows = [];
        $sum = ['total' => 0.0, 'billed' => 0.0, 'open' => 0.0];
        foreach ($orders as $order) {
            $billed = (float) ($order->billed ?? 0);
            $line = [
                'number' => $order->purchase_order_number,
                'date' => substr((string) $order->order_date, 0, 10),
                'expected' => $order->expected_delivery_date ? substr((string) $order->expected_delivery_date, 0, 10) : '',
                'vendor' => $names[$order->vendor_id] ?? '',
                'status' => $this->label($order->order_status),
                'billing' => $this->label($order->billing_status ?: 'unbilled'),
                'total' => round((float) $order->total_amount, 2),
                'billed' => round($billed, 2),
                'open' => round(max((float) $order->total_amount - $billed, 0), 2),
            ];
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        $rows[] = ['number' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'number', 'label' => __('PO #'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Order Date'), 'type' => 'date'],
                ['key' => 'expected', 'label' => __('Expected Delivery'), 'type' => 'date'],
                ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'billing', 'label' => __('Billing'), 'type' => 'text'],
                ['key' => 'total', 'label' => __('PO Total'), 'type' => 'money'],
                ['key' => 'billed', 'label' => __('Billed'), 'type' => 'money'],
                ['key' => 'open', 'label' => __('Open Commitment'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Open Orders'), 'value' => $orders->count(), 'type' => 'number'],
                ['label' => __('Open Commitment'), 'value' => round($sum['open'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Draft, cancelled, rejected, closed and fully billed orders are left out.')],
        ];
    }

    /** Bills that may be entered twice: same vendor and supplier invoice number, or same vendor, amount and date. */
    public function duplicateBills(array $filters): array
    {
        $bills = DB::table('purchase_invoices')
            ->where('created_by', creatorId())
            ->whereBetween('invoice_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('invoice_date')
            ->get(['id', 'invoice_number', 'supplier_invoice_number', 'invoice_date', 'vendor_id', 'total_amount', 'status']);

        $groups = [];
        foreach ($bills as $bill) {
            $supplierNumber = strtolower(trim((string) $bill->supplier_invoice_number));
            if ($supplierNumber !== '') {
                $groups['ref|'.$bill->vendor_id.'|'.$supplierNumber][] = $bill;
            }
            $groups['amt|'.$bill->vendor_id.'|'.number_format((float) $bill->total_amount, 2, '.', '').'|'.substr((string) $bill->invoice_date, 0, 10)][] = $bill;
        }

        $names = $this->parties->vendors($bills->pluck('vendor_id')->all());
        $rows = [];
        $seen = [];
        $groupCount = 0;
        foreach ($groups as $key => $members) {
            if (count($members) < 2) {
                continue;
            }
            $ids = collect($members)->pluck('id')->sort()->implode(',');
            if (isset($seen[$ids])) {
                continue;
            }
            $seen[$ids] = true;
            $groupCount++;
            $reason = str_starts_with($key, 'ref|') ? __('Same supplier invoice number') : __('Same amount and date');
            foreach ($members as $bill) {
                $rows[] = [
                    'group' => $groupCount,
                    'reason' => $reason,
                    'number' => $bill->invoice_number,
                    'supplier_number' => $bill->supplier_invoice_number,
                    'date' => substr((string) $bill->invoice_date, 0, 10),
                    'vendor' => $names[$bill->vendor_id] ?? '',
                    'status' => ucfirst((string) $bill->status),
                    'amount' => round((float) $bill->total_amount, 2),
                ];
            }
        }

        return [
            'columns' => [
                ['key' => 'group', 'label' => __('Group'), 'type' => 'number'],
                ['key' => 'reason', 'label' => __('Why'), 'type' => 'text'],
                ['key' => 'number', 'label' => __('Bill #'), 'type' => 'text'],
                ['key' => 'supplier_number', 'label' => __('Supplier Invoice #'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Bills Checked'), 'value' => $bills->count(), 'type' => 'number'],
                ['label' => __('Possible Duplicate Groups'), 'value' => $groupCount, 'type' => 'number', 'warning' => $groupCount > 0],
            ],
            'notes' => [__('These are possible duplicates to check by hand, not confirmed errors.')],
        ];
    }

    private function label(?string $value): string
    {
        return ucwords(str_replace('_', ' ', (string) $value));
    }
}
