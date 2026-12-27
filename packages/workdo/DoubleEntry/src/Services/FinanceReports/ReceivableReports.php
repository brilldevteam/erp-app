<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReceivableReports
{
    private const OPEN_INVOICE_STATUSES = ['posted', 'partial', 'overdue'];
    private const ISSUED_INVOICE_STATUSES = ['posted', 'partial', 'overdue', 'paid'];
    private const OPEN_NOTE_STATUSES = ['approved', 'partial'];

    public function __construct(private LedgerHelper $ledger, private PartyNames $parties, private SourceDocuments $sources)
    {
    }

    /**
     * Open invoices per customer, less unapplied credit notes and unallocated payments, against
     * the balance of the Accounts Receivable control account (1100) in the books.
     */
    public function reconciliation(array $filters): array
    {
        $invoices = DB::table('sales_invoices')
            ->where('created_by', creatorId())
            ->whereIn('status', self::OPEN_INVOICE_STATUSES)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as invoices, SUM(balance_amount) as balance')
            ->get()->keyBy('customer_id');

        $notes = DB::table('credit_notes')
            ->where('created_by', creatorId())
            ->whereIn('status', self::OPEN_NOTE_STATUSES)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(balance_amount) as balance')
            ->pluck('balance', 'customer_id');

        $unallocated = DB::table('customer_payments as p')
            ->leftJoin(DB::raw('(SELECT payment_id, SUM(allocated_amount) as allocated FROM customer_payment_allocations GROUP BY payment_id) a'), 'a.payment_id', '=', 'p.id')
            ->where('p.created_by', creatorId())
            ->where('p.status', 'cleared')
            ->groupBy('p.customer_id')
            ->selectRaw('p.customer_id, SUM(p.payment_amount - COALESCE(a.allocated, 0)) as unallocated')
            ->pluck('unallocated', 'p.customer_id');

        $customerIds = collect($invoices->keys())->merge($notes->keys())->merge($unallocated->keys())->unique()->all();
        $names = $this->parties->customers($customerIds);

        $rows = [];
        $sum = ['invoices' => 0, 'balance' => 0.0, 'notes' => 0.0, 'unallocated' => 0.0, 'net' => 0.0];
        foreach ($customerIds as $customerId) {
            $balance = (float) ($invoices[$customerId]->balance ?? 0);
            $note = (float) ($notes[$customerId] ?? 0);
            $open = max((float) ($unallocated[$customerId] ?? 0), 0);
            if (abs($balance) + abs($note) + abs($open) < 0.005) {
                continue;
            }
            $line = [
                'customer' => $names[$customerId] ?? __('Customer').' #'.$customerId,
                'invoices' => (int) ($invoices[$customerId]->invoices ?? 0),
                'balance' => round($balance, 2),
                'notes' => round($note, 2),
                'unallocated' => round($open, 2),
                'net' => round($balance - $note - $open, 2),
            ];
            $rows[] = $line + ['_drill' => $this->customerDrill((int) $customerId)];
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['net'] <=> $a['net']);
        $rows[] = ['customer' => __('Total')] + array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sum) + ['_style' => 'total', '_drill' => $this->customerDrill(null)];

        $control = $this->ledger->accountByCode(LedgerHelper::AR_CONTROL_CODE);
        $glBalance = $control ? round($this->ledger->balancesAsOf(now()->toDateString())[$control['id']] ?? 0, 2) : 0.0;
        $difference = round($sum['net'] - $glBalance, 2);

        return [
            'columns' => [
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'invoices', 'label' => __('Open Invoices'), 'type' => 'number'],
                ['key' => 'balance', 'label' => __('Invoices Balance'), 'type' => 'money'],
                ['key' => 'notes', 'label' => __('Unapplied Credit Notes'), 'type' => 'money'],
                ['key' => 'unallocated', 'label' => __('Unallocated Payments'), 'type' => 'money'],
                ['key' => 'net', 'label' => __('Net Receivable'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Subledger (Customers)'), 'value' => round($sum['net'], 2), 'type' => 'money'],
                ['label' => $control ? __('GL').' '.$control['label'] : __('GL Accounts Receivable (not found)'), 'value' => $glBalance, 'type' => 'money',
                    '_drill' => $control ? DrillDown::ledger([$control['id']], null, now()->toDateString()) : null],
                ['label' => __('Difference'), 'value' => $difference, 'type' => 'money', 'warning' => abs($difference) >= 0.01],
            ],
            'notes' => [
                __('Open invoices = posted, partly paid or overdue invoices. Drafts are not in the books yet.'),
                __('A difference usually means a journal was posted to Accounts Receivable by hand, or opening balances were entered differently.'),
            ],
        ];
    }

    public function salesRegister(array $filters): array
    {
        $invoices = DB::table('sales_invoices as i')
            ->leftJoin('quotation_salespersons as s', 's.id', '=', 'i.salesperson_id')
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', self::ISSUED_INVOICE_STATUSES)
            ->whereBetween('i.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->get(['i.id', 'i.invoice_number', 'i.invoice_date', 'i.customer_id', 'i.subtotal', 'i.discount_amount', 'i.tax_amount', 'i.total_amount',
                'i.paid_amount', 'i.balance_amount', 'i.status', 'i.currency_code', 's.name as salesperson']);

        $names = $this->parties->customers($invoices->pluck('customer_id')->all());
        $rows = [];
        $sum = ['subtotal' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
        foreach ($invoices as $invoice) {
            $line = [
                'date' => substr((string) $invoice->invoice_date, 0, 10),
                'number' => $invoice->invoice_number,
                'customer' => $names[$invoice->customer_id] ?? '',
                'salesperson' => $invoice->salesperson ?? '',
                'currency' => $invoice->currency_code ?: '',
                'subtotal' => round((float) $invoice->subtotal, 2),
                'discount' => round((float) $invoice->discount_amount, 2),
                'tax' => round((float) $invoice->tax_amount, 2),
                'total' => round((float) $invoice->total_amount, 2),
                'paid' => round((float) $invoice->paid_amount, 2),
                'balance' => round((float) $invoice->balance_amount, 2),
                'status' => ucfirst((string) $invoice->status),
            ];
            $rows[] = $line + ['_link' => ['number' => $this->sources->url('sales_invoice', (int) $invoice->id)]];
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        $rows[] = ['date' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Invoice #'), 'type' => 'text'],
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'salesperson', 'label' => __('Salesperson'), 'type' => 'text'],
                ['key' => 'currency', 'label' => __('Currency'), 'type' => 'text'],
                ['key' => 'subtotal', 'label' => __('Subtotal'), 'type' => 'money'],
                ['key' => 'discount', 'label' => __('Discount'), 'type' => 'money'],
                ['key' => 'tax', 'label' => __('VAT / Tax'), 'type' => 'money'],
                ['key' => 'total', 'label' => __('Total'), 'type' => 'money'],
                ['key' => 'paid', 'label' => __('Paid'), 'type' => 'money'],
                ['key' => 'balance', 'label' => __('Balance'), 'type' => 'money'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Invoices'), 'value' => $invoices->count(), 'type' => 'number'],
                ['label' => __('Total Invoiced'), 'value' => round($sum['total'], 2), 'type' => 'money'],
                ['label' => __('VAT / Tax'), 'value' => round($sum['tax'], 2), 'type' => 'money'],
                ['label' => __('Still Unpaid'), 'value' => round($sum['balance'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Draft invoices are left out. Amounts are in each invoice\'s own currency.')],
        ];
    }

    public function creditNotesRegister(array $filters): array
    {
        $notes = DB::table('credit_notes as n')
            ->leftJoin('sales_invoices as i', 'i.id', '=', 'n.invoice_id')
            ->where('n.created_by', creatorId())
            ->whereBetween('n.credit_note_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('n.credit_note_date')->orderBy('n.id')
            ->get(['n.id', 'n.invoice_id', 'n.credit_note_number', 'n.credit_note_date', 'n.customer_id', 'n.reason', 'n.status', 'n.approved_by',
                'n.total_amount', 'n.applied_amount', 'n.balance_amount', 'i.invoice_number']);

        $customers = $this->parties->customers($notes->pluck('customer_id')->all());
        $approvers = $this->parties->users($notes->pluck('approved_by')->all());
        $rows = [];
        $sum = ['total' => 0.0, 'applied' => 0.0, 'balance' => 0.0];
        foreach ($notes as $note) {
            $line = [
                'date' => substr((string) $note->credit_note_date, 0, 10),
                'number' => $note->credit_note_number,
                'customer' => $customers[$note->customer_id] ?? '',
                'invoice' => $note->invoice_number ?? '',
                'reason' => $note->reason ?? '',
                'status' => ucfirst((string) $note->status),
                'approver' => $approvers[$note->approved_by] ?? '',
                'total' => round((float) $note->total_amount, 2),
                'applied' => round((float) $note->applied_amount, 2),
                'balance' => round((float) $note->balance_amount, 2),
            ];
            $rows[] = $line + ['_link' => [
                'number' => $this->sources->url('credit_note', (int) $note->id),
                'invoice' => $note->invoice_number ? $this->sources->url('sales_invoice', (int) $note->invoice_id) : null,
            ]];
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        $rows[] = ['date' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Credit Note #'), 'type' => 'text'],
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'invoice', 'label' => __('Invoice'), 'type' => 'text'],
                ['key' => 'reason', 'label' => __('Reason'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'approver', 'label' => __('Approved By'), 'type' => 'text'],
                ['key' => 'total', 'label' => __('Total'), 'type' => 'money'],
                ['key' => 'applied', 'label' => __('Applied'), 'type' => 'money'],
                ['key' => 'balance', 'label' => __('Unapplied'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Credit Notes'), 'value' => $notes->count(), 'type' => 'number'],
                ['label' => __('Total Credited'), 'value' => round($sum['total'], 2), 'type' => 'money'],
            ],
        ];
    }

    public function collections(array $filters): array
    {
        $payments = DB::table('customer_payments')
            ->where('created_by', creatorId())
            ->where('status', 'cleared')
            ->whereBetween('payment_date', [$filters['from_date'], $filters['to_date']])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as payments, SUM(payment_amount) as total, MAX(payment_date) as last_date')
            ->orderByDesc('total')
            ->get();

        $names = $this->parties->customers($payments->pluck('customer_id')->all());
        $grandTotal = (float) $payments->sum('total');
        $period = ['from' => $filters['from_date'], 'to' => $filters['to_date']];
        $rows = [];
        foreach ($payments as $payment) {
            $rows[] = [
                'customer' => $names[$payment->customer_id] ?? '',
                'payments' => (int) $payment->payments,
                'last_date' => substr((string) $payment->last_date, 0, 10),
                'total' => round((float) $payment->total, 2),
                'share' => $grandTotal > 0 ? round((float) $payment->total / $grandTotal * 100, 1) : null,
                '_drill' => ['total' => DrillDown::documents('customer_payments', $period + ['party' => (int) $payment->customer_id])],
            ];
        }
        $rows[] = ['customer' => __('Total'), 'payments' => (int) $payments->sum('payments'), 'total' => round($grandTotal, 2), 'share' => $grandTotal > 0 ? 100.0 : null, '_style' => 'total',
            '_drill' => ['total' => DrillDown::documents('customer_payments', $period)]];

        return [
            'columns' => [
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'payments', 'label' => __('Payments'), 'type' => 'number'],
                ['key' => 'last_date', 'label' => __('Last Payment'), 'type' => 'date'],
                ['key' => 'total', 'label' => __('Collected'), 'type' => 'money'],
                ['key' => 'share', 'label' => __('% of Total'), 'type' => 'percent'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Customers Paying'), 'value' => $payments->count(), 'type' => 'number'],
                ['label' => __('Total Collected'), 'value' => round($grandTotal, 2), 'type' => 'money'],
            ],
            'notes' => [__('Collection targets and collectors are not set up in the system yet, so this shows cash received only.')],
        ];
    }

    /**
     * Days sales outstanding for the 12 months up to the chosen date:
     * receivables at month end / that month's invoiced sales x days in the month.
     */
    public function dso(array $filters): array
    {
        $end = Carbon::parse($filters['as_of_date'])->endOfMonth();
        $control = $this->ledger->accountByCode(LedgerHelper::AR_CONTROL_CODE);

        $rows = [];
        $dsoValues = [];
        for ($i = 11; $i >= 0; $i--) {
            $monthEnd = $end->copy()->subMonthsNoOverflow($i)->endOfMonth();
            $monthStart = $monthEnd->copy()->startOfMonth();
            $sales = (float) DB::table('sales_invoices')
                ->where('created_by', creatorId())
                ->whereIn('status', self::ISSUED_INVOICE_STATUSES)
                ->whereBetween('invoice_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->sum(DB::raw('COALESCE(base_amount, total_amount)'));
            $receivable = $control ? (float) ($this->ledger->balancesAsOf($monthEnd->toDateString())[$control['id']] ?? 0) : 0.0;
            $dso = $sales > 0 ? round($receivable / $sales * $monthEnd->day, 1) : null;
            if ($dso !== null) {
                $dsoValues[] = $dso;
            }
            $rows[] = [
                'month' => $monthEnd->format('Y-m'),
                'sales' => round($sales, 2),
                'receivable' => round($receivable, 2),
                'dso' => $dso,
                '_drill' => [
                    'sales' => DrillDown::documents('sales_invoices', ['from' => $monthStart->toDateString(), 'to' => $monthEnd->toDateString()]),
                    'receivable' => $control ? DrillDown::ledger([$control['id']], null, $monthEnd->toDateString()) : null,
                ],
            ];
        }

        $average = $dsoValues ? round(array_sum($dsoValues) / count($dsoValues), 1) : null;

        return [
            'columns' => [
                ['key' => 'month', 'label' => __('Month'), 'type' => 'text'],
                ['key' => 'sales', 'label' => __('Invoiced Sales'), 'type' => 'money'],
                ['key' => 'receivable', 'label' => __('Receivables at Month End'), 'type' => 'money'],
                ['key' => 'dso', 'label' => __('DSO (days)'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Latest DSO (days)'), 'value' => end($rows)['dso'], 'type' => 'number'],
                ['label' => __('12-Month Average (days)'), 'value' => $average, 'type' => 'number'],
            ],
            'notes' => [__('Receivables = balance of the Accounts Receivable control account. Months with no sales show no DSO.')],
        ];
    }

    /** Documents behind each amount of a customer's line (null = every customer). */
    private function customerDrill(?int $customerId): array
    {
        $party = $customerId ? ['party' => $customerId] : [];

        return [
            'balance' => DrillDown::documents('customer_invoices', $party),
            'notes' => DrillDown::documents('customer_credit_notes', $party),
            'unallocated' => DrillDown::documents('customer_unallocated', $party),
        ];
    }
}
