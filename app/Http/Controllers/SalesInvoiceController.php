<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesInvoiceItemTax;
use App\Models\InvoiceStatusHistory;
use App\Models\User;
use App\Models\Warehouse;
use App\Http\Requests\StoreSalesInvoiceRequest;
use App\Http\Requests\UpdateSalesInvoiceRequest;
use App\Http\Requests\RevertInvoiceToDraftRequest;
use App\Http\Requests\CancelInvoiceRequest;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Events\CreateSalesInvoice;
use App\Events\UpdateSalesInvoice;
use App\Events\DestroySalesInvoice;
use App\Events\PostSalesInvoice;
use App\Events\EditSalesInvoice;
use App\Models\EmailTemplate;
use App\Models\DocumentTemplate;
use App\Services\SalesInvoiceService;
use App\Services\InvoiceReversionService;
use App\Services\InvoiceCancellationService;
use App\Support\SalesItemTypes;
use App\Services\DocumentTemplates\DocumentTemplateService;
use Workdo\Quotation\Events\ConvertSalesQuotation;
use Workdo\Quotation\Models\SalesQuotation;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Services\PeriodLock;

class SalesInvoiceController extends Controller
{
    private function invoiceCustomers()
    {
        return User::query()
            ->leftJoin('customers', 'customers.user_id', '=', 'users.id')
            ->accountingCustomers(creatorId())
            ->select(
                'users.id',
                'users.name',
                'users.preferred_currency_code',
                'customers.company_name',
                'customers.contact_person_name',
                'customers.contact_person_email as email'
            )
            ->get();
    }

    private function invoiceTaxes()
    {
        return ProductServiceTax::query()
            ->where('created_by', creatorId())
            ->orderBy('tax_name')
            ->get(['id', 'tax_name', 'rate']);
    }

    private function revenueAccounts()
    {
        return ChartOfAccount::salesRevenueOptions(creatorId())
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name']);
    }

    private function productCatalog(): array
    {
        return [
            'categories' => ProductServiceCategory::where('created_by', creatorId())->orderBy('name')->get(['id', 'name']),
            'units' => ProductServiceUnit::where('created_by', creatorId())->orderBy('unit_name')->get(['id', 'unit_name']),
            'taxes' => $this->invoiceTaxes(),
        ];
    }

    private function checkInvoiceAccess(SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('manage-any-sales-invoices')) {
            return true;
        } elseif(Auth::user()->can('manage-own-sales-invoices')) {
            if($salesInvoice->creator_id != Auth::id() && $salesInvoice->customer_id != Auth::id()) {
                return false;
            }
            if($salesInvoice->creator_id != Auth::id() && Auth::user()->type == 'client' && $salesInvoice->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-sales-invoices')){
            $visibleInvoices = fn () => SalesInvoice::where(function($q) {
                if(Auth::user()->can('manage-any-sales-invoices')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-sales-invoices')) {
                    $q->where('creator_id', Auth::id())->orWhere('customer_id',Auth::id());
                    if(Auth::user()->type == 'client') {
                        $q->where('status','!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $query = $visibleInvoices()->with(['customer', 'customerDetails', 'items']);

            // Apply filters
            if ($request->customer_id) {
                $query->where('customer_id', $request->customer_id);
            }
            if ($request->warehouse_id) {
                $query->where('warehouse_id', $request->warehouse_id);
            }
            if ($request->status) {
                if ($request->status === 'overdue') {
                    $query->overdueReceivable();
                } else {
                    $query->where('status', $request->status);
                }
            }
            if (in_array($request->view, ['product', 'service'], true)) {
                $query->where('type', $request->view);
            } elseif ($request->view === 'overdue') {
                $query->overdueReceivable();
            }
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('sales_order_reference', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('customerDetails', function ($customer) use ($search) {
                            $customer->where('company_name', 'like', "%{$search}%")
                                ->orWhere('contact_person_name', 'like', "%{$search}%");
                        });
                });
            }
            if ($request->date_range) {
                $dates = explode(' - ', $request->date_range);
                if (count($dates) === 2) {
                    $query->whereBetween('invoice_date', [$dates[0], $dates[1]]);
                }
            }

        // Apply sorting
        $sortField = $request->get('sort', 'created_at');
        $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';

        // Validate sort field to prevent SQL injection
        $allowedSortFields = ['invoice_number', 'invoice_date', 'due_date', 'subtotal', 'tax_amount', 'total_amount', 'balance_amount', 'status', 'created_at'];
        if (!in_array($sortField, $allowedSortFields) || empty($sortField)) {
            $sortField = 'created_at';
        }

        // Imported invoices share timestamps, so the id keeps page order stable.
        $query->orderBy($sortField, $sortDirection)->orderBy('id', 'desc');

        $perPage = in_array((int) $request->get('per_page'), [10, 25, 50, 100], true) ? (int) $request->get('per_page') : 10;
        $invoices = $query->paginate($perPage)->through(function (SalesInvoice $invoice) {
            $invoice->setAttribute('is_overdue', $invoice->isOverdueReceivable());

            return $invoice;
        });
        $customers = $this->invoiceCustomers();
        $warehouses = Warehouse::where('is_active', true)->select('id', 'name')->where('created_by', creatorId())->get();

            return Inertia::render('Sales/Index', [
                'invoices' => $invoices,
                'customers' => $customers,
                'warehouses' => $warehouses,
                'summary' => [
                    'total' => $visibleInvoices()->count(),
                    'awaiting' => $visibleInvoices()->whereIn('status', SalesInvoice::RECEIVABLE_STATUSES)->where('balance_amount', '>', 0)->count(),
                    'overdue' => $visibleInvoices()->overdueReceivable()->count(),
                ],
                'filters' => $request->only(['customer_id', 'warehouse_id', 'status', 'search', 'date_range', 'view', 'sort', 'direction', 'per_page'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    /**
     * Active salespersons for the invoice form, plus the invoice's current one if it was since deactivated.
     */
    private function invoiceSalespersons(?int $currentId = null)
    {
        return \Workdo\Quotation\Models\QuotationSalesperson::where('created_by', creatorId())
            ->where(fn ($query) => $query->where('is_active', true)->when($currentId, fn ($query) => $query->orWhere('id', $currentId)))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);
    }

    public function create(Request $request)
    {
        if(Auth::user()->can('create-sales-invoices')){
            // Service-only staff land on the service form, and the other way round.
            $type = $request->query('type') === 'service' ? 'service' : 'product';
            if (!SalesItemTypes::allows(Auth::user(), $type)) {
                return redirect()->route('sales-invoices.create', ['type' => SalesItemTypes::allowed(Auth::user())[0]] + $request->query());
            }

            $customers = $this->invoiceCustomers();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Sales/Create', [
                'customers' => $customers,
                'salespersons' => $this->invoiceSalespersons(),
                'taxes' => $this->invoiceTaxes(),
                'warehouses' => $warehouses,
                'documentTemplates' => $this->activeTemplates(DocumentTemplate::TYPE_INVOICE),
                'productCatalog' => $this->productCatalog(),
                'revenueAccounts' => $this->revenueAccounts(),
                'costCentres' => \Workdo\Account\Services\CostCentres::options(),
                'projects' => \Workdo\Account\Services\Projects::options(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreSalesInvoiceRequest $request, SalesInvoiceService $invoiceService)
    {
        if(Auth::user()->can('create-sales-invoices')){
            if (
                $request->filled('quotation_id')
                && !Auth::user()->can('convert-to-invoice-quotations')
            ) {
                return back()->with('error', __('Permission denied'));
            }

            $invoice = $invoiceService->create(
                $request->validated(),
                Auth::id(),
                creatorId(),
            );

            try {

                CreateSalesInvoice::dispatch($request, $invoice);
                if ($invoice->quotation) {
                    ConvertSalesQuotation::dispatch($invoice->quotation, $invoice);
                }
                // Send sales invoice mail
                if(company_setting('Sales Invoice') == 'on') {
                    $emailData = [
                        'invoice_number' => $invoice->invoice_number ?? null,
                        'sales_customer_name' => $invoice->customer->name ?? null,
                        'warehouse_name' => $invoice->warehouse->name ?? null,
                        'total_amount' => $invoice->total_amount,
                        'discount_amount' => $invoice->discount_amount,
                    ];
                    $message = EmailTemplate::sendEmailTemplate('Sales Invoice', [$invoice->customer->email], $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('The sales invoice has been created successfully.'))
                            ->with('error', $message['error']);
                    }
                }
            } catch (\Throwable $th) {
                report($th);

                return redirect()
                    ->route('sales-invoices.index')
                    ->with('success', __('The sales invoice has been created successfully.'))
                    ->with('error', __('The invoice was created, but a notification or integration could not be completed.'));
            }


            return redirect()->route('sales-invoices.index')->with('success', __('The sales invoice has been created successfully.'));

        }
        else{
            return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function show(SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('view-sales-invoices') && $salesInvoice->created_by == creatorId()){
            if(!$this->checkInvoiceAccess($salesInvoice)) {
                return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
            }

            $salesInvoice->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'items.project:id,code,name', 'warehouse', 'quotation', 'costCentre:id,code,name', 'revenueAccount:id,account_code,account_name', 'statusHistory.actor:id,name']);

            $closedThrough = app(PeriodLock::class)->closedThrough(creatorId());

            return Inertia::render('Sales/View', [
                'invoice' => $salesInvoice,
                // Finance phase 2 D2a (provisional): the credit limit check of a draft, shown before posting.
                'creditCheck' => $salesInvoice->status === 'draft' && class_exists(\Workdo\DoubleEntry\Services\CreditLimitControl::class)
                    ? app(\Workdo\DoubleEntry\Services\CreditLimitControl::class)->check($salesInvoice) : null,
                // Finance phase 2 D2b (provisional): bad-debt write-offs of this invoice.
                'writeOff' => class_exists(\Workdo\DoubleEntry\Services\InvoiceWriteOffs::class) ? [
                    'enabled' => \Workdo\DoubleEntry\Services\InvoiceWriteOffs::enabled((int) $salesInvoice->created_by),
                    'can_write_off' => Auth::user()->can(\Workdo\DoubleEntry\Services\InvoiceWriteOffs::PERMISSION),
                    'can_cancel' => Auth::user()->can(\Workdo\DoubleEntry\Services\InvoiceWriteOffs::CANCEL_PERMISSION),
                    'rows' => app(\Workdo\DoubleEntry\Services\InvoiceWriteOffs::class)->forInvoice($salesInvoice),
                ] : null,
                'closedThrough' => $closedThrough,
                // An invoice of a closed month is cancelled with a credit note; it cannot go back to draft.
                'monthClosed' => $closedThrough !== null && $salesInvoice->invoice_date->toDateString() <= $closedThrough,
                'customers' => Auth::user()->can('create-customer-payments') ? $this->invoiceCustomers() : [],
                'bankAccounts' => Auth::user()->can('create-customer-payments')
                    ? \Workdo\Account\Models\BankAccount::where('created_by', creatorId())
                        ->where('is_active', true)
                        ->get(['id', 'account_name', 'account_number', 'bank_name'])
                    : [],
            ]);
        }
        else{
            return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function edit(SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('edit-sales-invoices') && $salesInvoice->created_by == creatorId()){
            if(!$this->checkInvoiceAccess($salesInvoice)) {
                return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
            }

            if ($salesInvoice->status != 'draft') {
                return redirect()->route('sales-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }

            $salesInvoice->load(['items.taxes']);

            EditSalesInvoice::dispatch($salesInvoice);

            $customers = $this->invoiceCustomers();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Sales/Edit', [
                'invoice' => $salesInvoice,
                'customers' => $customers,
                'salespersons' => $this->invoiceSalespersons($salesInvoice->salesperson_id),
                'taxes' => $this->invoiceTaxes(),
                'warehouses' => $warehouses,
                'documentTemplates' => $this->activeTemplates(DocumentTemplate::TYPE_INVOICE),
                'productCatalog' => $this->productCatalog(),
                'revenueAccounts' => $this->revenueAccounts(),
                'costCentres' => \Workdo\Account\Services\CostCentres::options($salesInvoice->cost_centre_id),
                'projects' => \Workdo\Account\Services\Projects::options($salesInvoice->items()->whereNotNull('project_id')->pluck('project_id')->all()),
            ]);
        }
        else{
            return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateSalesInvoiceRequest $request, SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('edit-sales-invoices') && $salesInvoice->created_by == creatorId()){
            if ($salesInvoice->status != 'draft') {
                return redirect()->route('sales-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }
            $currencyService = app(\Workdo\Account\Services\CurrencyConversionService::class);
            $lineAmountsAreBase = $request->boolean('line_amounts_are_base_currency');
            $items = $lineAmountsAreBase
                ? $currencyService->lineItemsFromBase($request->items, $request->currency_code, $request->exchange_rate, creatorId())
                : $request->items;
            $totals = $this->calculateTotals($items);
            $currency = $lineAmountsAreBase
                ? $currencyService->transactionValuesFromBase($request->validated(), $totals['total_amount'], $this->calculateTotals($request->items)['total_amount'])
                : $currencyService->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

            $updated = app(AuditTrail::class)->record($salesInvoice, 'changed', function () use ($request, $salesInvoice, $totals, $currency, $items) {
            $salesInvoice->invoice_date = $request->invoice_date;
            $salesInvoice->sales_order_reference = $request->sales_order_reference;
            $salesInvoice->due_date = $request->due_date;
            $salesInvoice->customer_id = $request->customer_id;
            $salesInvoice->document_template_id = app(DocumentTemplateService::class)
                ->resolveForDocument(DocumentTemplate::TYPE_INVOICE, creatorId(), $request->document_template_id)
                ->id;
            $salesInvoice->warehouse_id = $salesInvoice->type === 'product' && $request->filled('warehouse_id')
                ? $request->warehouse_id
                : null;
            $salesInvoice->revenue_account_id = $request->revenue_account_id;
            $salesInvoice->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($request->input('cost_centre_id'), $salesInvoice->cost_centre_id);
            $salesInvoice->salesperson_id = $request->filled('salesperson_id') ? $request->salesperson_id : null;
            $salesInvoice->payment_terms = $request->payment_terms;
            $salesInvoice->subject = $request->subject;
            $salesInvoice->notes = $request->notes;
            $salesInvoice->currency_code = $currency['currency_code'];
            $salesInvoice->base_currency_code = $currency['base_currency_code'];
            $salesInvoice->exchange_rate = $currency['exchange_rate'];
            $salesInvoice->base_amount = $currency['base_amount'];
            $salesInvoice->subtotal = $totals['subtotal'];
            $salesInvoice->tax_amount = $totals['tax_amount'];
            $salesInvoice->discount_amount = $totals['discount_amount'];
            $salesInvoice->total_amount = $totals['total_amount'];
            $salesInvoice->balance_amount = $totals['total_amount'];
            $salesInvoice->save();

            // Delete existing items and recreate. A closed project may stay only on the same line it was on.
            $originalProjects = $salesInvoice->items()->pluck('project_id', 'id')->all();
            // Each original line id may be sent once and must belong to this invoice, so a kept project cannot spread.
            $sentIds = array_map('intval', array_filter(array_column(array_values($items), 'id'), fn ($id) => $id !== null && $id !== ''));
            if (count($sentIds) !== count(array_unique($sentIds)) || array_diff($sentIds, array_keys($originalProjects))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => __('The selected invoice line is not available.')]);
            }
            $salesInvoice->items()->delete();
            $this->createInvoiceItems($salesInvoice->id, $items, $originalProjects);
            }, status: 'draft');
            if ($updated === false) {
                return redirect()->route('sales-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }

            // Dispatch event for packages to handle their fields
            UpdateSalesInvoice::dispatch($request, $salesInvoice);

            return redirect()->route('sales-invoices.index')->with('success', __('The sales invoice details are updated successfully.'));
        }
        else{
            return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('delete-sales-invoices')){
            // Only drafts can be deleted: posted, partial, overdue and paid invoices stay for the record.
            if ($salesInvoice->status !== 'draft') {
                return back()->withErrors(['error' => __('Only draft invoices can be deleted.')]);
            }

            // Dispatch event before deletion
            $deleted = app(AuditTrail::class)->record($salesInvoice, 'deleted', function () use ($salesInvoice) {
                DestroySalesInvoice::dispatch($salesInvoice);
                // The database would delete the quotation of the invoice too. It can be converted again instead.
                foreach (SalesQuotation::where('invoice_id', $salesInvoice->id)->get() as $quotation) {
                    app(AuditTrail::class)->record($quotation, 'conversion_undone', fn () => $quotation->update(['converted_to_invoice' => false, 'invoice_id' => null]));
                }

                return $salesInvoice->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->withErrors(['error' => __('Only draft invoices can be deleted.')]);
            }

            return redirect()->route('sales-invoices.index')->with('success', __('The sales invoice has been deleted.'));
        }
        else{
            return redirect()->route('sales-invoices.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateTotals($items)
    {
        return \App\Services\SalesLineAmounts::totals($items);
    }

    private function createInvoiceItems($invoiceId, $items, array $originalProjects = [])
    {
        foreach (array_values($items) as $index => $itemData) {
            $item = new SalesInvoiceItem();
            $item->invoice_id = $invoiceId;
            $item->product_id = $itemData['product_id'] ?? null;
            $item->item_name = $itemData['item_name'] ?? null;
            $item->description = $itemData['description'] ?? '';
            $item->discount_type = $itemData['discount_type'] ?? 'percentage';
            $item->discount_value = $itemData['discount_value'] ?? 0;
            $item->quantity = $itemData['quantity'];
            $item->unit_price = $itemData['unit_price'];
            $item->discount_percentage = $itemData['discount_percentage'] ?? 0;
            $item->tax_percentage = $itemData['tax_percentage'] ?? 0;
            $lineId = isset($itemData['id']) ? (int) $itemData['id'] : 0;
            $keep = $lineId && !empty($originalProjects[$lineId]) ? [(int) $originalProjects[$lineId]] : [];
            $item->project_id = \Workdo\Account\Services\Projects::resolve($itemData['project_id'] ?? null, $keep, "items.$index.project_id");
            $item->save();

            if (!empty($itemData['product_id']) && array_key_exists('description', $itemData)) {
                \App\Services\SalesLineAmounts::syncProductDescription(
                    (int) $itemData['product_id'],
                    $itemData['description'],
                    creatorId()
                );
            }

            // Store individual taxes
            if (isset($itemData['taxes']) && is_array($itemData['taxes'])) {
                foreach ($itemData['taxes'] as $tax) {
                    $salesInvoiceItemTax = new SalesInvoiceItemTax();
                    $salesInvoiceItemTax->item_id = $item->id;
                    $salesInvoiceItemTax->tax_name = $tax['tax_name'];
                    $salesInvoiceItemTax->tax_rate = $tax['tax_rate'] ?? $tax['rate'] ?? 0;
                    $salesInvoiceItemTax->save();
                }
            }
        }
    }

    private function activeTemplates(string $type)
    {
        app(DocumentTemplateService::class)->ensureDefault(creatorId(), $type);

        return DocumentTemplate::query()
            ->forCompany(creatorId())
            ->forType($type)
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);
    }

    public function post(Request $request, SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('post-sales-invoices')){
        $creditWarning = null;
        try {
            app(AuditTrail::class)->record($salesInvoice, 'posted', function () use ($salesInvoice, $request, &$creditWarning) {
                $lockedInvoice = SalesInvoice::whereKey($salesInvoice->id)->lockForUpdate()->firstOrFail();
                if ($lockedInvoice->status !== 'draft') {
                    throw new \RuntimeException(__('Only draft invoices can be posted.'));
                }
                // Finance phase 2 D2a (provisional, off unless switched on): customer credit limit, checked under lock.
                if (class_exists(\Workdo\DoubleEntry\Services\CreditLimitControl::class)) {
                    $creditWarning = app(\Workdo\DoubleEntry\Services\CreditLimitControl::class)->assertCanPost($lockedInvoice, $request->input('credit_limit_override_reason'));
                }

                PostSalesInvoice::dispatch($lockedInvoice);
                $lockedInvoice->update(['status' => 'posted']);
                InvoiceStatusHistory::create([
                    'document_type' => 'sales_invoice',
                    'document_id' => $lockedInvoice->id,
                    'from_status' => 'draft',
                    'to_status' => 'posted',
                    'action' => 'posted',
                    'reason' => 'Invoice posted',
                    'metadata' => ['invoice_number' => $lockedInvoice->invoice_number],
                    'actor_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);
            });
        } catch (\Throwable $th) {
            return back()->with('error', $th->getMessage());
        }

        return back()->with('success', trim(__('The sales invoice has been posted successfully.').' '.($creditWarning ?? '')));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function cancel(CancelInvoiceRequest $request, SalesInvoice $salesInvoice, InvoiceCancellationService $service)
    {
        if (!Auth::user()->can('revert-sales-invoices-to-draft') || $salesInvoice->created_by != creatorId() || !$this->checkInvoiceAccess($salesInvoice)) {
            return back()->with('error', __('Permission denied'));
        }

        try {
            $note = $service->sales($salesInvoice, $request->validated('reason'), $request->validated('date'));
        } catch (\Throwable $th) {
            report($th);

            return back()->with('error', $th instanceof \Illuminate\Database\QueryException ? __('The invoice could not be cancelled.') : $th->getMessage());
        }

        return redirect()->route('sales-invoices.show', $salesInvoice)
            ->with('success', __('The invoice was cancelled with credit note :number.', ['number' => $note->credit_note_number]));
    }

    public function revertToDraft(RevertInvoiceToDraftRequest $request, SalesInvoice $salesInvoice, InvoiceReversionService $service)
    {
        if (!Auth::user()->can('revert-sales-invoices-to-draft')) {
            return back()->with('error', __('Permission denied'));
        }

        try {
            $service->sales($salesInvoice, $request->validated('reason'));
        } catch (\Throwable $th) {
            report($th);
            return back()->with('error', $th->getMessage());
        }

        return redirect()->route('sales-invoices.edit', $salesInvoice)
            ->with('success', __('The sales invoice was reverted to draft. Its accounting and stock effects were reversed.'));
    }

    public function getWarehouseProducts(Request $request)
    {
        $canEditInvoice = Auth::user()->can('create-sales-invoices') || Auth::user()->can('edit-sales-invoices');
        if($canEditInvoice){
            $validated = $request->validate([
                'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            ]);
            $warehouseId = $validated['warehouse_id'] ?? null;

            if ($warehouseId && !Warehouse::where('id', $warehouseId)->where('created_by', creatorId())->exists()) {
                return response()->json([], 404);
            }

            $productsQuery = ProductServiceItem::select('id', 'name', 'sku', 'description', 'long_description', 'sale_price', 'tax_ids', 'unit', 'type', 'category_id')
                ->where('is_active', true)
                ->where(function ($query) {
                    $query->whereNull('type')->orWhere('type', '!=', 'service');
                })
                ->where('created_by', creatorId())
                ->with(['category:id,name', 'unitRelation:id,unit_name']);

            if ($warehouseId) {
                $productsQuery
                    ->with(['warehouseStocks' => function($q) use ($warehouseId) {
                        $q->where('warehouse_id', $warehouseId);
                    }]);
            }
            else {
                $productsQuery->with('warehouseStocks:product_id,quantity');
            }

            $products = $productsQuery
                ->get()
                ->map(function ($product) use ($warehouseId) {
                    $productData = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'description' => \App\Services\SalesLineAmounts::description($product->long_description ?: $product->description),
                        'sale_price' => $product->sale_price,
                        'unit' => $product->unit,
                        'unit_name' => $product->unitRelation?->unit_name,
                        'type' => $product->type,
                        'category_id' => $product->category_id,
                        'category_name' => $product->category?->name,
                        'taxes' => $product->taxes->map(function ($tax) {
                            return [
                                'id' => $tax->id,
                                'tax_name' => $tax->tax_name,
                                'rate' => $tax->rate
                            ];
                        })
                    ];

                    if ($warehouseId) {
                        $stock = $product->warehouseStocks->first();
                        $productData['stock_quantity'] = $stock ? $stock->quantity : 0;
                    } else {
                        $productData['stock_quantity'] = $product->warehouseStocks->sum('quantity');
                    }

                    return $productData;
                });
            return response()->json($products);
        }
        else{
            return response()->json([], 403);
        }
    }

    public function getServices(Request $request)
    {
        $canEditInvoice = Auth::user()->can('create-sales-invoices') || Auth::user()->can('edit-sales-invoices');
        if($canEditInvoice){
            $services = ProductServiceItem::select('id', 'name', 'sku', 'description', 'long_description', 'sale_price', 'tax_ids', 'unit', 'type', 'category_id')
                ->where('is_active', true)
                ->where('type', 'service')
                ->where('created_by', creatorId())
                ->with(['category:id,name', 'unitRelation:id,unit_name'])
                ->get()
                ->map(function ($service) {
                    return [
                        'id' => $service->id,
                        'name' => $service->name,
                        'sku' => $service->sku,
                        'description' => \App\Services\SalesLineAmounts::description($service->long_description ?: $service->description),
                        'sale_price' => $service->sale_price,
                        'unit' => $service->unit,
                        'unit_name' => $service->unitRelation?->unit_name,
                        'type' => $service->type,
                        'category_id' => $service->category_id,
                        'category_name' => $service->category?->name,
                        'taxes' => $service->taxes->map(function ($tax) {
                            return [
                                'id' => $tax->id,
                                'tax_name' => $tax->tax_name,
                                'rate' => $tax->rate
                            ];
                        })
                    ];
                });
            return response()->json($services);
        }
        else{
            return response()->json([], 403);
        }
    }

    /**
     * Copy an invoice into a new draft dated today, keeping the customer, lines, discounts and taxes.
     * Payments, posting and the quotation link are not copied; stock and accounting change only when it is posted.
     */
    public function duplicate(SalesInvoice $salesInvoice)
    {
        if (!Auth::user()->can('create-sales-invoices') || $salesInvoice->created_by != creatorId()) {
            return back()->with('error', __('Permission denied'));
        }

        if (!SalesItemTypes::allows(Auth::user(), $salesInvoice->type)) {
            return back()->with('error', __('Permission denied'));
        }

        // Shakir #51 (C1a 8b): a copy is a new choice, so it may not take a closed project.
        $closedProjects = \Workdo\Account\Models\FinanceProject::forCompany()->where('status', 'closed')
            ->whereIn('id', $salesInvoice->items()->whereNotNull('project_id')->pluck('project_id'))->pluck('code');
        if ($closedProjects->isNotEmpty()) {
            return back()->with('error', __('This invoice cannot be duplicated because its lines use closed project :projects. Change those lines first.', ['projects' => $closedProjects->implode(', ')]));
        }

        $duplicate = app(AuditTrail::class)->created(function () use ($salesInvoice) {
            // Copy from a freshly loaded record so only real columns are replicated.
            $salesInvoice = SalesInvoice::with('items.taxes')->findOrFail($salesInvoice->id);
            $paymentDays = $salesInvoice->invoice_date && $salesInvoice->due_date
                ? $salesInvoice->invoice_date->diffInDays($salesInvoice->due_date, false)
                : 0;

            $duplicate = $salesInvoice->replicate();
            $duplicate->invoice_number = null;
            $duplicate->quotation_id = null;
            $duplicate->invoice_date = now()->startOfDay();
            $duplicate->due_date = now()->startOfDay()->addDays(max(0, (int) $paymentDays));
            $duplicate->status = 'draft';
            $duplicate->paid_amount = 0;
            $duplicate->balance_amount = $salesInvoice->total_amount;
            $duplicate->creator_id = Auth::id();
            $duplicate->save();

            foreach ($salesInvoice->items as $item) {
                $newItem = $item->replicate();
                $newItem->invoice_id = $duplicate->id;
                $newItem->creator_id = Auth::id();
                $newItem->save();

                foreach ($item->taxes as $tax) {
                    $newTax = $tax->replicate();
                    $newTax->item_id = $newItem->id;
                    $newTax->save();
                }
            }

            return $duplicate;
        });

        return back()->with('success', __('Invoice duplicated as draft :number.', ['number' => $duplicate->invoice_number]));
    }

    public function print(SalesInvoice $salesInvoice)
    {
        if(Auth::user()->can('download-sales-invoices') && $salesInvoice->created_by == creatorId() && $this->checkInvoiceAccess($salesInvoice)){
            $salesInvoice->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'items.project:id,code,name', 'warehouse', 'costCentre:id,code,name']);
            $templateService = app(DocumentTemplateService::class);
            $template = $templateService->resolveForDocument(
                DocumentTemplate::TYPE_INVOICE,
                creatorId(),
                $salesInvoice->document_template_id
            );

            return Inertia::render('Sales/Print', [
                'invoice' => $salesInvoice,
                'documentTemplate' => $template,
                'templateDocument' => $templateService->documentFromModel(DocumentTemplate::TYPE_INVOICE, $salesInvoice, $template),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
