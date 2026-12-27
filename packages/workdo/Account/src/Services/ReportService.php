<?php

namespace Workdo\Account\Services;

use Workdo\Account\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Multi-currency documents store amounts in their own currency (e.g. USD). Reports are in the
     * company's base currency, so every amount is converted at its own document's exchange rate.
     */
    private function rate(string $table): string
    {
        return "COALESCE(NULLIF({$table}.exchange_rate, 0), 1)";
    }

    private function base(string $column, string $table, ?string $alias = null): \Illuminate\Contracts\Database\Query\Expression
    {
        return DB::raw("ROUND({$table}.{$column} * " . $this->rate($table) . ', 2) as ' . ($alias ?? $column));
    }

    private function sumBase(string $column, string $table): \Illuminate\Contracts\Database\Query\Expression
    {
        return DB::raw("COALESCE(SUM({$table}.{$column} * " . $this->rate($table) . '), 0)');
    }

    public function getInvoiceAging($filters = [])
    {
        $asOfDate = $filters['as_of_date'] ?? date('Y-m-d');
        $customerId = $filters['customer_id'] ?? null;
        $invoiceDateFrom = $filters['invoice_date_from'] ?? null;
        $invoiceDateTo = $filters['invoice_date_to'] ?? null;
        $agingBucket = $filters['aging_bucket'] ?? null;

        $invoiceQuery = DB::table('sales_invoices')
            ->where('sales_invoices.created_by', creatorId())
            ->leftJoin('users', 'sales_invoices.customer_id', '=', 'users.id')
            ->leftJoin('customers', function ($join) {
                $join->on('sales_invoices.customer_id', '=', 'customers.user_id')
                    ->on('sales_invoices.created_by', '=', 'customers.created_by');
            })
            ->leftJoin('quotation_salespersons as aging_sp', function ($join) {
                $join->on('aging_sp.id', '=', 'sales_invoices.salesperson_id')
                    ->on('aging_sp.created_by', '=', 'sales_invoices.created_by');
            })
            ->where('users.type', 'client')
            ->where('sales_invoices.invoice_date', '<=', $asOfDate);
        $invoiceQuery = OutstandingDocumentService::apply(
            $invoiceQuery,
            'sales_invoices.status',
            'sales_invoices.balance_amount'
        );

        $invoiceQuery->when($customerId, fn ($query) =>
            $query->where('sales_invoices.customer_id', $customerId));
        $invoiceQuery->when($invoiceDateFrom, fn ($query) =>
            $query->whereDate('sales_invoices.invoice_date', '>=', $invoiceDateFrom));
        $invoiceQuery->when($invoiceDateTo, fn ($query) =>
            $query->whereDate('sales_invoices.invoice_date', '<=', $invoiceDateTo));

        $invoices = $invoiceQuery
            ->select(
                'sales_invoices.id',
                'sales_invoices.invoice_number',
                'sales_invoices.invoice_date',
                'sales_invoices.due_date',
                $this->base('balance_amount', 'sales_invoices', 'balance'),
                DB::raw('COALESCE(customers.company_name, users.name) as customer_name'),
                'customers.customer_code as account_code',
                'customers.credit_limit',
                'users.id as customer_id',
                'aging_sp.name as salesperson_name',
                'sales_invoices.currency_code',
                'sales_invoices.balance_amount as document_balance',
                DB::raw('DATEDIFF("' . $asOfDate . '", sales_invoices.due_date) as days_overdue')
            )
            ->orderBy('customer_name')
            ->orderBy('sales_invoices.due_date')
            ->orderBy('sales_invoices.invoice_number')
            ->get();

        $aging = [
            'current' => 0,
            '1_30_days' => 0,
            '31_60_days' => 0,
            '61_90_days' => 0,
            'over_90_days' => 0,
            'total' => 0
        ];

        $customerData = [];

        foreach ($invoices as $invoice) {
            $balance = (float) $invoice->balance;
            $days = $invoice->days_overdue;

            if ($days <= 0) {
                $bucket = 'current';
            } elseif ($days <= 30) {
                $bucket = '1_30_days';
            } elseif ($days <= 60) {
                $bucket = '31_60_days';
            } elseif ($days <= 90) {
                $bucket = '61_90_days';
            } else {
                $bucket = 'over_90_days';
            }

            if ($agingBucket && $bucket !== $agingBucket) {
                continue;
            }

            $aging[$bucket] += $balance;
            $aging['total'] += $balance;

            if (!isset($customerData[$invoice->customer_id])) {
                $customerData[$invoice->customer_id] = [
                    'customer_name' => $invoice->customer_name,
                    'account_code' => $invoice->account_code,
                    // Null means no limit is set; it is not a limit of 0.
                    'credit_limit' => $invoice->credit_limit === null ? null : (float) $invoice->credit_limit,
                    'invoices' => [],
                    'current' => 0,
                    '1_30_days' => 0,
                    '31_60_days' => 0,
                    '61_90_days' => 0,
                    'over_90_days' => 0,
                    'total' => 0
                ];
            }

            $invoiceAging = [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date,
                'due_date' => $invoice->due_date,
                'salesperson' => $invoice->salesperson_name,
                'currency_code' => $invoice->currency_code,
                'document_balance' => $invoice->document_balance === null ? null : (float) $invoice->document_balance,
                'current' => 0,
                '1_30_days' => 0,
                '31_60_days' => 0,
                '61_90_days' => 0,
                'over_90_days' => 0,
                'total' => $balance,
            ];
            $invoiceAging[$bucket] = $balance;

            $customerData[$invoice->customer_id][$bucket] += $balance;
            $customerData[$invoice->customer_id]['total'] += $balance;
            $customerData[$invoice->customer_id]['invoices'][] = $invoiceAging;
        }

        return [
            'aging_summary' => $aging,
            'customers' => array_values($customerData),
            'as_of_date' => $asOfDate,
            'filter_options' => [
                'customers' => DB::table('users')
                    ->leftJoin('customers', function ($join) {
                        $join->on('users.id', '=', 'customers.user_id')
                            ->on('users.created_by', '=', 'customers.created_by');
                    })
                    ->where('users.created_by', creatorId())
                    ->where('users.type', 'client')
                    ->select('users.id', DB::raw('COALESCE(customers.company_name, users.name) as name'))
                    ->orderBy('name')
                    ->get(),
            ],
        ];
    }

    /** Open bills on or before a date, each with its balance in company currency and its aging bucket. */
    public function openBills(string $asOfDate): \Illuminate\Support\Collection
    {
        $billQuery = DB::table('purchase_invoices')
            ->where('purchase_invoices.created_by', creatorId())
            ->leftJoin('users', 'purchase_invoices.vendor_id', '=', 'users.id')
            ->where('users.type', 'vendor')
            ->where('purchase_invoices.invoice_date', '<=', $asOfDate);

        return OutstandingDocumentService::apply(
            $billQuery,
            'purchase_invoices.status',
            'purchase_invoices.balance_amount'
        )
            ->select(
                'purchase_invoices.id',
                'purchase_invoices.invoice_number as bill_number',
                'purchase_invoices.due_date',
                'purchase_invoices.status',
                $this->base('balance_amount', 'purchase_invoices', 'balance'),
                'users.name as vendor_name',
                'users.id as vendor_id'
            )
            ->selectRaw('DATEDIFF(?, purchase_invoices.due_date) as days_overdue', [$asOfDate])
            ->get()
            ->each(function ($bill) {
                $days = (int) $bill->days_overdue;
                $bill->bucket = match (true) {
                    $days <= 0 => 'current',
                    $days <= 30 => '1_30_days',
                    $days <= 60 => '31_60_days',
                    $days <= 90 => '61_90_days',
                    $days <= 120 => '91_120_days',
                    default => 'over_120_days',
                };
            });
    }

    public function getBillAging($filters = [])
    {
        $asOfDate = $filters['as_of_date'] ?? date('Y-m-d');
        $buckets = ['current' => 0, '1_30_days' => 0, '31_60_days' => 0, '61_90_days' => 0, '91_120_days' => 0, 'over_120_days' => 0, 'total' => 0];

        $aging = $buckets;
        $vendorData = [];
        foreach ($this->openBills($asOfDate) as $bill) {
            $balance = (float) $bill->balance;
            $vendorData[$bill->vendor_id] ??= ['vendor_id' => $bill->vendor_id, 'vendor_name' => $bill->vendor_name] + $buckets;

            foreach ([$bill->bucket, 'total'] as $key) {
                $aging[$key] += $balance;
                $vendorData[$bill->vendor_id][$key] += $balance;
            }
        }

        return [
            'aging_summary' => $aging,
            'vendors' => array_values($vendorData),
            'as_of_date' => $asOfDate
        ];
    }

    public function getTaxSummary($filters = [])
    {
        $fromDate = $filters['from_date'] ?? date('Y-01-01');
        $toDate = $filters['to_date'] ?? date('Y-12-31');

        // Get tax collected from sales invoices
        $taxCollected = DB::table('sales_invoice_item_taxes')
            ->join('sales_invoice_items', 'sales_invoice_item_taxes.item_id', '=', 'sales_invoice_items.id')
            ->join('sales_invoices', 'sales_invoice_items.invoice_id', '=', 'sales_invoices.id')
            ->where('sales_invoices.created_by', creatorId())
            ->whereNotIn('sales_invoices.status', ['draft', 'cancelled'])
            ->whereBetween('sales_invoices.invoice_date', [$fromDate, $toDate])
            ->select(
                'sales_invoice_item_taxes.tax_name',
                'sales_invoice_item_taxes.tax_rate',
                DB::raw('SUM((sales_invoice_items.unit_price * sales_invoice_items.quantity - sales_invoice_items.discount_amount) * sales_invoice_item_taxes.tax_rate / 100 * ' . $this->rate('sales_invoices') . ') as tax_amount')
            )
            ->groupBy('sales_invoice_item_taxes.tax_name', 'sales_invoice_item_taxes.tax_rate')
            ->get();

        // Get tax paid on purchases
        $taxPaid = DB::table('purchase_invoice_item_taxes')
            ->join('purchase_invoice_items', 'purchase_invoice_item_taxes.item_id', '=', 'purchase_invoice_items.id')
            ->join('purchase_invoices', 'purchase_invoice_items.invoice_id', '=', 'purchase_invoices.id')
            ->where('purchase_invoices.created_by', creatorId())
            ->whereNotIn('purchase_invoices.status', ['draft', 'cancelled'])
            ->whereBetween('purchase_invoices.invoice_date', [$fromDate, $toDate])
            ->select(
                'purchase_invoice_item_taxes.tax_name',
                'purchase_invoice_item_taxes.tax_rate',
                DB::raw('SUM((purchase_invoice_items.unit_price * purchase_invoice_items.quantity - purchase_invoice_items.discount_amount) * purchase_invoice_item_taxes.tax_rate / 100 * ' . $this->rate('purchase_invoices') . ') as tax_amount')
            )
            ->groupBy('purchase_invoice_item_taxes.tax_name', 'purchase_invoice_item_taxes.tax_rate')
            ->get();

        $totalCollected = round((float) $taxCollected->sum('tax_amount'), 2);
        $totalPaid = round((float) $taxPaid->sum('tax_amount'), 2);

        return [
            'tax_collected' => [
                'items' => $taxCollected->map(fn($t) => [
                    'tax_name' => $t->tax_name . ' (' . $t->tax_rate . '%)',
                    'amount' => round((float) $t->tax_amount, 2)
                ]),
                'total' => $totalCollected
            ],
            'tax_paid' => [
                'items' => $taxPaid->map(fn($t) => [
                    'tax_name' => $t->tax_name . ' (' . $t->tax_rate . '%)',
                    'amount' => round((float) $t->tax_amount, 2)
                ]),
                'total' => $totalPaid
            ],
            'net_tax_liability' => $totalCollected - $totalPaid,
            'from_date' => $fromDate,
            'to_date' => $toDate
        ];
    }

    public function getCustomerBalanceSummary($filters = [])
    {
        $asOfDate = $filters['as_of_date'] ?? date('Y-m-d');
        $showZeroBalances = $filters['show_zero_balances'] ?? false;

        $customers = DB::table('users')
            ->where('created_by', creatorId())
            ->where('type', 'client')
            ->select('id', 'name', 'email')
            ->get();

        $balances = [];
        $totalBalance = 0;

        foreach ($customers as $customer) {
            $invoiced = (float) DB::table('sales_invoices')
                ->where('customer_id', $customer->id)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->where('invoice_date', '<=', $asOfDate)
                ->value($this->sumBase('total_amount', 'sales_invoices'));

            $returns = (float) DB::table('sales_invoice_returns')
                ->where('customer_id', $customer->id)
                ->whereIn('status', ['approved', 'completed'])
                ->where('return_date', '<=', $asOfDate)
                ->value($this->sumBase('total_amount', 'sales_invoice_returns'));

            $balance = (float) DB::table('sales_invoices')
                ->where('customer_id', $customer->id)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->where('invoice_date', '<=', $asOfDate)
                ->value($this->sumBase('balance_amount', 'sales_invoices'));

            $netInvoiced = $invoiced - $returns;
            $paid = $invoiced - $balance;

            if (!$showZeroBalances && abs($balance) < 0.01) {
                continue;
            }

            $balances[] = [
                'customer_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'total_invoiced' => $invoiced,
                'total_returns' => $returns,
                'net_invoiced' => $netInvoiced,
                'total_paid' => $paid,
                'balance' => $balance
            ];

            $totalBalance += $balance;
        }

        usort($balances, fn($a, $b) => $b['balance'] <=> $a['balance']);

        return [
            'customers' => $balances,
            'total_balance' => $totalBalance,
            'as_of_date' => $asOfDate
        ];
    }

    public function getVendorBalanceSummary($filters = [])
    {
        $asOfDate = $filters['as_of_date'] ?? date('Y-m-d');
        $showZeroBalances = $filters['show_zero_balances'] ?? false;

        $vendors = DB::table('users')
            ->where('created_by', creatorId())
            ->where('type', 'vendor')
            ->select('id', 'name', 'email')
            ->get();

        $balances = [];
        $totalBalance = 0;

        foreach ($vendors as $vendor) {
            $billed = (float) DB::table('purchase_invoices')
                ->where('vendor_id', $vendor->id)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->where('invoice_date', '<=', $asOfDate)
                ->value($this->sumBase('total_amount', 'purchase_invoices'));

            $returns = (float) DB::table('purchase_returns')
                ->where('vendor_id', $vendor->id)
                ->whereIn('status', ['approved', 'completed'])
                ->where('return_date', '<=', $asOfDate)
                ->value($this->sumBase('total_amount', 'purchase_returns'));

            $balance = (float) DB::table('purchase_invoices')
                ->where('vendor_id', $vendor->id)
                ->whereNotIn('status', ['draft', 'cancelled'])
                ->where('invoice_date', '<=', $asOfDate)
                ->value($this->sumBase('balance_amount', 'purchase_invoices'));

            $netBilled = $billed - $returns;
            $paid = $billed - $balance;

            if (!$showZeroBalances && abs($balance) < 0.01) {
                continue;
            }

            $balances[] = [
                'vendor_id' => $vendor->id,
                'vendor_name' => $vendor->name,
                'vendor_email' => $vendor->email,
                'total_billed' => $billed,
                'total_returns' => $returns,
                'net_billed' => $netBilled,
                'total_paid' => $paid,
                'balance' => $balance
            ];

            $totalBalance += $balance;
        }

        usort($balances, fn($a, $b) => $b['balance'] <=> $a['balance']);

        return [
            'vendors' => $balances,
            'total_balance' => $totalBalance,
            'as_of_date' => $asOfDate
        ];
    }

    public function getCustomerDetail($customerId, $filters = [])
    {
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $customer = DB::table('users')
            ->where('id', $customerId)
            ->where('created_by', creatorId())
            ->where('type', 'client')
            ->select('id', 'name', 'email')
            ->first();

        if (!$customer) {
            return null;
        }

        $invoicesQuery = DB::table('sales_invoices')
            ->where('customer_id', $customerId)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->select('invoice_number', 'invoice_date as date', 'due_date', $this->base('subtotal', 'sales_invoices'), $this->base('tax_amount', 'sales_invoices'), $this->base('total_amount', 'sales_invoices'), $this->base('balance_amount', 'sales_invoices'), 'status');

        if ($startDate) $invoicesQuery->where('invoice_date', '>=', $startDate);
        if ($endDate) $invoicesQuery->where('invoice_date', '<=', $endDate);
        $invoices = $invoicesQuery->orderBy('invoice_date', 'desc')->get();

        $returnsQuery = DB::table('sales_invoice_returns')
            ->where('customer_id', $customerId)
            ->whereIn('status', ['approved', 'completed'])
            ->select('return_number', 'return_date as date', $this->base('subtotal', 'sales_invoice_returns'), $this->base('tax_amount', 'sales_invoice_returns'), $this->base('total_amount', 'sales_invoice_returns'), 'status');

        if ($startDate) $returnsQuery->where('return_date', '>=', $startDate);
        if ($endDate) $returnsQuery->where('return_date', '<=', $endDate);
        $returns = $returnsQuery->orderBy('return_date', 'desc')->get();

        $creditNotesQuery = DB::table('credit_notes')
            ->where('customer_id', $customerId)
            ->whereIn('status', ['approved', 'partial', 'applied'])
            ->select('credit_note_number', 'credit_note_date as date', $this->base('total_amount', 'credit_notes'), $this->base('applied_amount', 'credit_notes'), $this->base('balance_amount', 'credit_notes'), 'status');

        if ($startDate) $creditNotesQuery->where('credit_note_date', '>=', $startDate);
        if ($endDate) $creditNotesQuery->where('credit_note_date', '<=', $endDate);
        $creditNotes = $creditNotesQuery->orderBy('credit_note_date', 'desc')->get();

        $paymentsQuery = DB::table('customer_payments')
            ->leftJoin('bank_accounts', 'customer_payments.bank_account_id', '=', 'bank_accounts.id')
            ->where('customer_payments.customer_id', $customerId)
            ->select('customer_payments.payment_number', 'customer_payments.payment_date as date', $this->base('payment_amount', 'customer_payments', 'amount'), 'customer_payments.reference_number', 'customer_payments.payment_mode', 'customer_payments.status', 'bank_accounts.account_name as bank_account');

        if ($startDate) $paymentsQuery->where('payment_date', '>=', $startDate);
        if ($endDate) $paymentsQuery->where('payment_date', '<=', $endDate);
        $payments = $paymentsQuery->orderBy('payment_date', 'desc')->get();

        return [
            'customer' => $customer,
            'date_range' => ['start_date' => $startDate, 'end_date' => $endDate],
            'invoices' => $invoices,
            'returns' => $returns,
            'credit_notes' => $creditNotes,
            'payments' => $payments,
            'summary' => [
                'total_invoiced' => round((float) $invoices->sum('total_amount'), 2),
                'total_returns' => round((float) $returns->sum('total_amount'), 2),
                'total_credit_notes' => round((float) $creditNotes->sum('total_amount'), 2),
                'total_payments' => round((float) $payments->sum('amount'), 2),
                'balance' => round((float) $invoices->sum('balance_amount'), 2)
            ]
        ];
    }

    /**
     * Supplier statement in company currency: non-draft bills raise what we owe,
     * cleared payments and non-draft debit notes lower it. A cancelled bill stays,
     * offset by its debit note. Purchase returns are left out because each approved
     * return already creates a debit note, and 0-value payments (which only apply
     * a debit note) are left out because they move no money.
     */
    public function getVendorStatement($vendorId, ?string $startDate, ?string $endDate): ?array
    {
        $vendor = DB::table('users')->where('id', $vendorId)->where('created_by', creatorId())
            ->where('type', 'vendor')->select('id', 'name', 'email')->first();
        if (!$vendor) {
            return null;
        }
        $details = DB::table('vendors')->where('user_id', $vendorId)->where('created_by', creatorId())->first();

        $bills = DB::table('purchase_invoices')->where('vendor_id', $vendorId)->where('created_by', creatorId())
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->select('id', DB::raw("'bill' as type"), 'invoice_number as number', 'invoice_date as date', $this->base('total_amount', 'purchase_invoices', 'amount'));
        $payments = DB::table('vendor_payments')->where('vendor_id', $vendorId)->where('created_by', creatorId())
            ->where('status', 'cleared')->where('payment_amount', '!=', 0)
            ->select('id', DB::raw("'payment' as type"), 'payment_number as number', 'payment_date as date', $this->base('payment_amount', 'vendor_payments', 'amount'));
        $debitNotes = DB::table('debit_notes')->where('vendor_id', $vendorId)->where('created_by', creatorId())
            ->where('status', '!=', 'draft')
            ->select('id', DB::raw("'debit_note' as type"), 'debit_note_number as number', 'debit_note_date as date', $this->base('total_amount', 'debit_notes', 'amount'));
        $all = DB::query()->fromSub($bills->unionAll($payments)->unionAll($debitNotes), 'vendor_statement');

        $sign = fn ($row) => $row->type === 'bill' ? (float) $row->amount : -(float) $row->amount;
        $opening = $startDate ? round((float) (clone $all)->whereDate('date', '<', $startDate)->get()->sum($sign), 2) : 0.0;
        $rows = (clone $all)->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->whereDate('date', '<=', $endDate))
            ->orderBy('date')->orderByRaw("FIELD(type, 'bill', 'debit_note', 'payment')")->orderBy('id')->get();

        $balance = $opening;
        $entries = $rows->map(function ($row) use (&$balance) {
            $credit = $row->type === 'bill' ? (float) $row->amount : 0.0;
            $debit = $row->type === 'bill' ? 0.0 : (float) $row->amount;
            $balance = round($balance + $credit - $debit, 2);
            return ['date' => $row->date, 'type' => $row->type, 'number' => $row->number, 'debit' => $debit, 'credit' => $credit, 'running_balance' => $balance];
        })->values()->all();

        return [
            'vendor' => $vendor,
            'details' => $details,
            'data' => $entries,
            'opening_balance' => $opening,
            'closing_balance' => round($balance, 2),
            'base_currency' => app(CurrencyConversionService::class)->baseCurrency(creatorId()),
        ];
    }

    public function getVendorDetail($vendorId, $filters = [])
    {
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $vendor = DB::table('users')
            ->where('id', $vendorId)
            ->where('created_by', creatorId())
            ->where('type', 'vendor')
            ->select('id', 'name', 'email')
            ->first();

        if (!$vendor) {
            return null;
        }

        $invoicesQuery = DB::table('purchase_invoices')
            ->where('vendor_id', $vendorId)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->select('invoice_number', 'invoice_date as date', 'due_date', $this->base('subtotal', 'purchase_invoices'), $this->base('tax_amount', 'purchase_invoices'), $this->base('total_amount', 'purchase_invoices'), $this->base('balance_amount', 'purchase_invoices'), 'status');

        if ($startDate) $invoicesQuery->where('invoice_date', '>=', $startDate);
        if ($endDate) $invoicesQuery->where('invoice_date', '<=', $endDate);
        $invoices = $invoicesQuery->orderBy('invoice_date', 'desc')->get();

        $returnsQuery = DB::table('purchase_returns')
            ->where('vendor_id', $vendorId)
            ->whereIn('status', ['approved', 'completed'])
            ->select('return_number', 'return_date as date', $this->base('subtotal', 'purchase_returns'), $this->base('tax_amount', 'purchase_returns'), $this->base('total_amount', 'purchase_returns'), 'status');

        if ($startDate) $returnsQuery->where('return_date', '>=', $startDate);
        if ($endDate) $returnsQuery->where('return_date', '<=', $endDate);
        $returns = $returnsQuery->orderBy('return_date', 'desc')->get();

        $debitNotesQuery = DB::table('debit_notes')
            ->where('vendor_id', $vendorId)
            ->whereIn('status', ['approved', 'partial', 'applied'])
            ->select('debit_note_number', 'debit_note_date as date', $this->base('total_amount', 'debit_notes'), $this->base('applied_amount', 'debit_notes'), $this->base('balance_amount', 'debit_notes'), 'status');

        if ($startDate) $debitNotesQuery->where('debit_note_date', '>=', $startDate);
        if ($endDate) $debitNotesQuery->where('debit_note_date', '<=', $endDate);
        $debitNotes = $debitNotesQuery->orderBy('debit_note_date', 'desc')->get();

        $paymentsQuery = DB::table('vendor_payments')
            ->leftJoin('bank_accounts', 'vendor_payments.bank_account_id', '=', 'bank_accounts.id')
            ->where('vendor_payments.vendor_id', $vendorId)
            ->select('vendor_payments.payment_number', 'vendor_payments.payment_date as date', $this->base('payment_amount', 'vendor_payments', 'amount'), 'vendor_payments.reference_number', 'vendor_payments.payment_mode', 'vendor_payments.status', 'bank_accounts.account_name as bank_account');

        if ($startDate) $paymentsQuery->where('payment_date', '>=', $startDate);
        if ($endDate) $paymentsQuery->where('payment_date', '<=', $endDate);
        $payments = $paymentsQuery->orderBy('payment_date', 'desc')->get();

        return [
            'vendor' => $vendor,
            'date_range' => ['start_date' => $startDate, 'end_date' => $endDate],
            'invoices' => $invoices,
            'returns' => $returns,
            'debit_notes' => $debitNotes,
            'payments' => $payments,
            'summary' => [
                'total_invoiced' => round((float) $invoices->sum('total_amount'), 2),
                'total_returns' => round((float) $returns->sum('total_amount'), 2),
                'total_debit_notes' => round((float) $debitNotes->sum('total_amount'), 2),
                'total_payments' => round((float) $payments->sum('amount'), 2),
                'balance' => round((float) $invoices->sum('balance_amount'), 2)
            ]
        ];
    }
}
