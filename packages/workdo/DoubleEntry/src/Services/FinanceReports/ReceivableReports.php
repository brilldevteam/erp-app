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
            ->tap(fn ($query) => CurrencyFilter::apply($query, 'i.currency_code', $filters['currency'] ?? ''))
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->get(['i.id', 'i.invoice_number', 'i.invoice_date', 'i.customer_id', 'i.subtotal', 'i.discount_amount', 'i.tax_amount', 'i.total_amount',
                'i.paid_amount', 'i.balance_amount', 'i.status', 'i.currency_code', 'i.exchange_rate', 's.name as salesperson']);

        $names = $this->parties->customers($invoices->pluck('customer_id')->all());
        $rows = [];
        $sum = ['subtotal' => 0.0, 'discount' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
        $baseSum = ['total_base' => 0.0, 'balance_base' => 0.0];
        $currencies = [];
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
                'total_base' => round((float) $invoice->total_amount * self::rate($invoice->exchange_rate), 2),
                'balance_base' => round((float) $invoice->balance_amount * self::rate($invoice->exchange_rate), 2),
                'status' => ucfirst((string) $invoice->status),
            ];
            $rows[] = $line + ['_link' => ['number' => $this->sources->url('sales_invoice', (int) $invoice->id)]];
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
            foreach ($baseSum as $key => $value) {
                $baseSum[$key] += $line[$key];
            }
            $currencies[$line['currency']] = true;
        }
        // Document-currency columns are only added up when every invoice is in one currency.
        $oneCurrency = count($currencies) <= 1;
        $rows[] = ['date' => __('Total')]
            + array_map(fn ($v) => $oneCurrency ? round($v, 2) : null, $sum)
            + array_map(fn ($v) => round($v, 2), $baseSum)
            + ['_style' => 'total'];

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
                ['key' => 'total_base', 'label' => __('Total (Company Currency)'), 'type' => 'money'],
                ['key' => 'balance_base', 'label' => __('Balance (Company Currency)'), 'type' => 'money'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Invoices'), 'value' => $invoices->count(), 'type' => 'number'],
                ['label' => __('Total Invoiced'), 'value' => round($baseSum['total_base'], 2), 'type' => 'money'],
                ['label' => __('Still Unpaid'), 'value' => round($baseSum['balance_base'], 2), 'type' => 'money'],
            ],
            'notes' => [
                __('Draft invoices are left out. Subtotal to Balance are in each invoice\'s own currency; the two Company Currency columns convert at each invoice\'s exchange rate.'),
                __('Own-currency columns are only totalled when every invoice is in the same currency.'),
            ],
        ];
    }

    /** One row per invoice line: which products and services were sold, on which invoice. */
    public function salesByProductLine(array $filters): array
    {
        $lines = DB::table('sales_invoice_items as it')
            ->join('sales_invoices as i', 'i.id', '=', 'it.invoice_id')
            ->leftJoin('product_service_items as p', function ($join) {
                $join->on('p.id', '=', 'it.product_id')->on('p.created_by', '=', 'i.created_by');
            })
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', self::ISSUED_INVOICE_STATUSES)
            ->whereBetween('i.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('i.invoice_date')->orderBy('i.id')->orderBy('it.id')
            ->get(['i.id as invoice_id', 'i.invoice_number', 'i.invoice_date', 'i.customer_id', 'i.currency_code', 'i.exchange_rate',
                'it.product_id', 'it.item_name', 'p.name as product_name', 'it.quantity', 'it.unit_price',
                'it.discount_amount', 'it.tax_amount', 'it.total_amount']);

        $names = $this->parties->customers($lines->pluck('customer_id')->unique()->all());
        $rows = [];
        $sum = ['net_base' => 0.0, 'tax_base' => 0.0, 'total_base' => 0.0];
        foreach ($lines as $line) {
            $rate = self::rate($line->exchange_rate);
            $net = (float) $line->quantity * (float) $line->unit_price - (float) ($line->discount_amount ?? 0);
            $row = [
                'date' => substr((string) $line->invoice_date, 0, 10),
                'number' => $line->invoice_number,
                'customer' => $names[$line->customer_id] ?? '',
                'item' => $line->product_name ?: ($line->item_name ?: __('Unknown')),
                'quantity' => round((float) $line->quantity, 4),
                'unit_price' => round((float) $line->unit_price, 2),
                'currency' => $line->currency_code ?: '',
                'net' => round($net, 2),
                'net_base' => round($net * $rate, 2),
                'tax_base' => round((float) $line->tax_amount * $rate, 2),
                'total_base' => round((float) $line->total_amount * $rate, 2),
            ];
            $rows[] = $row + ['_link' => ['number' => $this->sources->url('sales_invoice', (int) $line->invoice_id)]];
            foreach ($sum as $key => $value) {
                $sum[$key] += $row[$key];
            }
        }
        $rows[] = ['date' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Invoice #'), 'type' => 'text'],
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'item', 'label' => __('Product / Service'), 'type' => 'text'],
                ['key' => 'quantity', 'label' => __('Quantity'), 'type' => 'number'],
                ['key' => 'unit_price', 'label' => __('Unit Price'), 'type' => 'money'],
                ['key' => 'currency', 'label' => __('Currency'), 'type' => 'text'],
                ['key' => 'net', 'label' => __('Net (Own Currency)'), 'type' => 'money'],
                ['key' => 'net_base', 'label' => __('Net (Company Currency)'), 'type' => 'money'],
                ['key' => 'tax_base', 'label' => __('VAT / Tax (Company Currency)'), 'type' => 'money'],
                ['key' => 'total_base', 'label' => __('Total (Company Currency)'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Lines'), 'value' => $lines->count(), 'type' => 'number'],
                ['label' => __('Net Sales'), 'value' => round($sum['net_base'], 2), 'type' => 'money'],
                ['label' => __('Total Invoiced'), 'value' => round($sum['total_base'], 2), 'type' => 'money'],
            ],
            'notes' => [
                __('Draft invoices are left out. Net = quantity x unit price less the line discount, before tax.'),
                __('Company Currency columns convert at each invoice\'s exchange rate.'),
            ],
        ];
    }

    /** A document's exchange rate to the company currency; a missing or zero rate means the document is already in it. */
    private static function rate($rate): float
    {
        $rate = (float) $rate;

        return $rate > 0 ? $rate : 1.0;
    }

    public function creditNotesRegister(array $filters): array
    {
        $notes = DB::table('credit_notes as n')
            ->leftJoin('sales_invoices as i', 'i.id', '=', 'n.invoice_id')
            ->where('n.created_by', creatorId())
            ->whereBetween('n.credit_note_date', [$filters['from_date'], $filters['to_date']])
            ->tap(fn ($query) => CurrencyFilter::apply($query, 'n.currency_code', $filters['currency'] ?? ''))
            ->orderBy('n.credit_note_date')->orderBy('n.id')
            ->get(['n.id', 'n.invoice_id', 'n.credit_note_number', 'n.credit_note_date', 'n.customer_id', 'n.reason', 'n.status', 'n.approved_by',
                'n.total_amount', 'n.applied_amount', 'n.balance_amount', 'n.currency_code', 'n.exchange_rate', 'i.invoice_number']);

        $customers = $this->parties->customers($notes->pluck('customer_id')->all());
        $approvers = $this->parties->users($notes->pluck('approved_by')->all());
        $rows = [];
        $sum = ['total' => 0.0, 'applied' => 0.0, 'balance' => 0.0];
        $baseSum = ['total_base' => 0.0, 'balance_base' => 0.0];
        $currencies = [];
        foreach ($notes as $note) {
            $line = [
                'date' => substr((string) $note->credit_note_date, 0, 10),
                'number' => $note->credit_note_number,
                'customer' => $customers[$note->customer_id] ?? '',
                'invoice' => $note->invoice_number ?? '',
                'reason' => $note->reason ?? '',
                'status' => ucfirst((string) $note->status),
                'approver' => $approvers[$note->approved_by] ?? '',
                'currency' => $note->currency_code ?: '',
                'total' => round((float) $note->total_amount, 2),
                'applied' => round((float) $note->applied_amount, 2),
                'balance' => round((float) $note->balance_amount, 2),
                'total_base' => round((float) $note->total_amount * self::rate($note->exchange_rate), 2),
                'balance_base' => round((float) $note->balance_amount * self::rate($note->exchange_rate), 2),
            ];
            $rows[] = $line + ['_link' => [
                'number' => $this->sources->url('credit_note', (int) $note->id),
                'invoice' => $note->invoice_number ? $this->sources->url('sales_invoice', (int) $note->invoice_id) : null,
            ]];
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
            foreach ($baseSum as $key => $value) {
                $baseSum[$key] += $line[$key];
            }
            $currencies[$line['currency']] = true;
        }
        $oneCurrency = count($currencies) <= 1;
        $rows[] = ['date' => __('Total')] + array_map(fn ($v) => $oneCurrency ? round($v, 2) : null, $sum)
            + array_map(fn ($v) => round($v, 2), $baseSum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Credit Note #'), 'type' => 'text'],
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'invoice', 'label' => __('Invoice'), 'type' => 'text'],
                ['key' => 'reason', 'label' => __('Reason'), 'type' => 'text'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'text'],
                ['key' => 'approver', 'label' => __('Approved By'), 'type' => 'text'],
                ['key' => 'currency', 'label' => __('Currency'), 'type' => 'text'],
                ['key' => 'total', 'label' => __('Total'), 'type' => 'money'],
                ['key' => 'applied', 'label' => __('Applied'), 'type' => 'money'],
                ['key' => 'balance', 'label' => __('Unapplied'), 'type' => 'money'],
                ['key' => 'total_base', 'label' => __('Total (Company Currency)'), 'type' => 'money'],
                ['key' => 'balance_base', 'label' => __('Unapplied (Company Currency)'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Credit Notes'), 'value' => $notes->count(), 'type' => 'number'],
                ['label' => __('Total Credited'), 'value' => round($baseSum['total_base'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Total, Applied and Unapplied are in each credit note\'s own currency and are only totalled when every note is in the same currency. The Company Currency columns convert at each note\'s exchange rate.')],
        ];
    }

    public function collections(array $filters): array
    {
        $payments = DB::table('customer_payments')
            ->where('created_by', creatorId())
            ->where('status', 'cleared')
            ->whereBetween('payment_date', [$filters['from_date'], $filters['to_date']])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) as payments, SUM(payment_amount * COALESCE(NULLIF(exchange_rate, 0), 1)) as total, MAX(payment_date) as last_date')
            ->orderByDesc('total')
            ->get();
        $baseCurrency = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(creatorId());
        $foreign = [];
        DB::table('customer_payments')->where('created_by', creatorId())->where('status', 'cleared')
            ->whereBetween('payment_date', [$filters['from_date'], $filters['to_date']])
            ->whereNotNull('currency_code')->where('currency_code', '!=', '')->where('currency_code', '!=', $baseCurrency)
            ->groupBy('customer_id', 'currency_code')->orderBy('currency_code')
            ->selectRaw('customer_id, currency_code, SUM(payment_amount) as amount')->get()
            ->each(function ($row) use (&$foreign) {
                $foreign[(int) $row->customer_id][] = $row->currency_code.' '.number_format((float) $row->amount, 2, '.', '');
            });

        $names = $this->parties->customers($payments->pluck('customer_id')->all());
        $grandTotal = (float) $payments->sum('total');
        $period = ['from' => $filters['from_date'], 'to' => $filters['to_date']];
        // Stage C4 (Shakir #25): the customer's current Responsible user (collector), and monthly targets per user.
        $collectors = \Workdo\DoubleEntry\Services\Collectors::options((int) creatorId());
        // customer_payments.customer_id is the customer's login (users.id), not customers.id.
        $responsible = DB::table('customers')->where('created_by', creatorId())->whereIn('user_id', $payments->pluck('customer_id')->all())
            ->pluck('responsible_user_id', 'user_id')->all();
        $rows = [];
        foreach ($payments as $payment) {
            $userId = $responsible[$payment->customer_id] ?? null;
            $rows[] = [
                'customer' => $names[$payment->customer_id] ?? '',
                'responsible' => $userId ? ($collectors[$userId] ?? \App\Models\User::whereKey($userId)->value('name') ?? '') : '',
                'payments' => (int) $payment->payments,
                'last_date' => substr((string) $payment->last_date, 0, 10),
                'total' => round((float) $payment->total, 2),
                'share' => $grandTotal > 0 ? round((float) $payment->total / $grandTotal * 100, 1) : null,
                'foreign' => implode('; ', $foreign[(int) $payment->customer_id] ?? []),
                '_drill' => ['total' => DrillDown::documents('customer_payments', $period + ['party' => (int) $payment->customer_id])],
            ];
        }
        $rows[] = ['customer' => __('Total'), 'payments' => (int) $payments->sum('payments'), 'total' => round($grandTotal, 2), 'share' => $grandTotal > 0 ? 100.0 : null, '_style' => 'total',
            '_drill' => ['total' => DrillDown::documents('customer_payments', $period)]];

        // Collected vs target per responsible user. A month's target counts in full when the period touches that month.
        $fromMonth = substr((string) $filters['from_date'], 0, 7);
        $toMonth = substr((string) $filters['to_date'], 0, 7);
        $targets = DB::table('collection_targets')->where('created_by', creatorId())->whereBetween('month', [$fromMonth, $toMonth])
            ->groupBy('user_id')->selectRaw('user_id, SUM(amount) as amount')->pluck('amount', 'user_id')->all();
        $collectedBy = [];
        foreach ($payments as $payment) {
            $userId = (int) ($responsible[$payment->customer_id] ?? 0);
            $collectedBy[$userId] = ($collectedBy[$userId] ?? 0) + (float) $payment->total;
        }
        $userIds = array_values(array_unique(array_merge(array_map('intval', array_keys($targets)), array_keys(array_filter($collectedBy, fn ($v, $k) => $k > 0, ARRAY_FILTER_USE_BOTH)))));
        $targetTotal = 0.0;
        if ($userIds !== [] || isset($collectedBy[0])) {
            $rows[] = ['customer' => __('Collected vs target by responsible user'), '_style' => 'section'];
            $userNames = \App\Models\User::whereIn('id', $userIds)->pluck('name', 'id')->all();
            usort($userIds, fn ($a, $b) => strcmp((string) ($userNames[$a] ?? ''), (string) ($userNames[$b] ?? '')));
            foreach ($userIds as $userId) {
                $collected = round($collectedBy[$userId] ?? 0, 2);
                $target = isset($targets[$userId]) ? round((float) $targets[$userId], 2) : null;
                $targetTotal += (float) $target;
                $rows[] = ['customer' => $userNames[$userId] ?? ('#'.$userId), 'total' => $collected, 'target' => $target,
                    'achieved' => $target !== null && $target > 0 ? round($collected / $target * 100, 1) : null];
            }
            if (isset($collectedBy[0])) {
                $rows[] = ['customer' => __('No responsible user'), 'total' => round($collectedBy[0], 2)];
            }
        }

        return [
            'columns' => [
                ['key' => 'customer', 'label' => __('Customer'), 'type' => 'text'],
                ['key' => 'responsible', 'label' => __('Responsible'), 'type' => 'text'],
                ['key' => 'payments', 'label' => __('Payments'), 'type' => 'number'],
                ['key' => 'last_date', 'label' => __('Last Payment'), 'type' => 'date'],
                ['key' => 'total', 'label' => __('Collected'), 'type' => 'money'],
                ['key' => 'target', 'label' => __('Target'), 'type' => 'money'],
                ['key' => 'achieved', 'label' => __('% of Target'), 'type' => 'percent'],
                ['key' => 'share', 'label' => __('% of Total'), 'type' => 'percent'],
                ['key' => 'foreign', 'label' => __('Received in Foreign Currency'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Customers Paying'), 'value' => $payments->count(), 'type' => 'number'],
                ['label' => __('Total Collected'), 'value' => round($grandTotal, 2), 'type' => 'money'],
                ['label' => __('Total Target'), 'value' => round($targetTotal, 2), 'type' => 'money'],
            ],
            'notes' => [
                __('Responsible is the user set for the customer today on the Collectors and Targets page. A payment counts for that user even if it came in before the user was set.'),
                __('A month\'s target counts in full when the chosen period includes any day of that month. % of Target is empty when no target is set.'),
                __('Collected is in the company currency, converted at each payment\'s exchange rate. Received in Foreign Currency shows the amounts paid in another currency, in that currency.'),
            ],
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

    /**
     * DSO per customer group (Shakir item 26): open invoice balances against the last 90 days of sales.
     * Receivables are today's open balances of invoices dated up to the date, so the figure is exact
     * only when the date is today.
     */
    public function dsoByCustomerGroup(array $filters): array
    {
        $asOf = Carbon::parse($filters['as_of_date']);
        $days = 90;
        $since = $asOf->copy()->subDays($days - 1)->toDateString();
        $base = fn (string $column) => DB::raw("SUM(i.$column * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as $column");
        $query = fn () => DB::table('sales_invoices as i')
            ->leftJoin('customers as c', function ($join) {
                $join->on('c.user_id', '=', 'i.customer_id')->on('c.created_by', '=', 'i.created_by');
            })
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', self::ISSUED_INVOICE_STATUSES)
            ->groupBy(DB::raw("COALESCE(NULLIF(TRIM(c.customer_group), ''), '')"))
            ->select(DB::raw("COALESCE(NULLIF(TRIM(c.customer_group), ''), '') as grp"));

        $sales = $query()->whereBetween('i.invoice_date', [$since, $asOf->toDateString()])->addSelect($base('total_amount'))->pluck('total_amount', 'grp');
        $open = $query()->where('i.invoice_date', '<=', $asOf->toDateString())->addSelect($base('balance_amount'))->pluck('balance_amount', 'grp');

        $groups = collect($sales->keys())->merge($open->keys())->unique()->sort(fn ($a, $b) => [$a === '', $a] <=> [$b === '', $b])->values();
        $rows = [];
        $sum = ['sales' => 0.0, 'receivable' => 0.0];
        foreach ($groups as $group) {
            $groupSales = (float) ($sales[$group] ?? 0);
            $receivable = (float) ($open[$group] ?? 0);
            if (abs($groupSales) < 0.005 && abs($receivable) < 0.005) {
                continue;
            }
            $rows[] = [
                'group' => $group === '' ? __('No group') : $group,
                'sales' => round($groupSales, 2),
                'receivable' => round($receivable, 2),
                'dso' => $groupSales > 0 ? round($receivable / $groupSales * $days, 1) : null,
            ];
            $sum['sales'] += $groupSales;
            $sum['receivable'] += $receivable;
        }
        $totalDso = $sum['sales'] > 0 ? round($sum['receivable'] / $sum['sales'] * $days, 1) : null;
        $rows[] = ['group' => __('Total'), 'sales' => round($sum['sales'], 2), 'receivable' => round($sum['receivable'], 2), 'dso' => $totalDso, '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'group', 'label' => __('Customer Group'), 'type' => 'text'],
                ['key' => 'sales', 'label' => __('Sales, Last 90 Days'), 'type' => 'money'],
                ['key' => 'receivable', 'label' => __('Open Receivables'), 'type' => 'money'],
                ['key' => 'dso', 'label' => __('DSO (days)'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'summary' => [['label' => __('DSO, All Groups (days)'), 'value' => $totalDso, 'type' => 'number']],
            'notes' => [
                __('DSO = open receivables / sales of the last 90 days x 90. Amounts in the company currency. A group with no sales in the 90 days shows no DSO.'),
                __('Open receivables are today\'s unpaid balances of invoices dated up to the chosen date, so choose today for an exact figure.'),
                __('The group is set on the customer (Customer group, under Billing preferences).'),
            ],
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
