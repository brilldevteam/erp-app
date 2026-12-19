<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceAttachment;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseInvoiceItemTax;
use App\Models\InvoiceStatusHistory;
use App\Models\User;
use App\Models\Warehouse;
use App\Http\Requests\StorePurchaseInvoiceRequest;
use App\Http\Requests\UpdatePurchaseInvoiceRequest;
use App\Http\Requests\RevertInvoiceToDraftRequest;
use App\Http\Requests\CancelInvoiceRequest;
use App\Services\InvoiceCancellationService;
use Workdo\Account\Services\PeriodLock;
use App\Services\InvoiceReversionService;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Illuminate\Http\Request;
use Workdo\Account\Models\ChartOfAccount;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use App\Events\CreatePurchaseInvoice;
use App\Events\UpdatePurchaseInvoice;
use App\Events\DestroyPurchaseInvoice;
use App\Events\PostPurchaseInvoice;
use App\Events\EditPurchaseInvoice;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Schema;
use Workdo\Taskly\Models\ProjectContract;
use Workdo\Account\Services\CurrencyConversionService;


class PurchaseInvoiceController extends Controller
{
    private function purchaseProducts()
    {
        return ProductServiceItem::query()
            ->with(['category:id,name', 'unitRelation:id,unit_name'])
            ->withSum('warehouseStocks as stock_quantity', 'quantity')
            ->where('is_active', true)
            ->where('created_by', creatorId())
            ->get(['id', 'name', 'sku', 'description', 'sale_price', 'purchase_price', 'tax_ids', 'category_id', 'unit', 'type'])
            ->map(fn ($product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'description' => $product->description,
                'sale_price' => $product->sale_price,
                'purchase_price' => $product->purchase_price,
                'category_id' => $product->category_id,
                'category_name' => $product->category?->name,
                'unit' => $product->unit,
                'unit_name' => $product->unitRelation?->unit_name,
                'type' => $product->type,
                'stock_quantity' => (float) ($product->stock_quantity ?? 0),
                'taxes' => $product->taxes->map(fn ($tax) => [
                    'id' => $tax->id,
                    'tax_name' => $tax->tax_name,
                    'rate' => $tax->rate,
                ]),
            ]);
    }

    private function productCatalog(): array
    {
        return [
            'categories' => ProductServiceCategory::where('created_by', creatorId())->orderBy('name')->get(['id', 'name']),
            'units' => ProductServiceUnit::where('created_by', creatorId())->orderBy('unit_name')->get(['id', 'unit_name']),
            'taxes' => ProductServiceTax::where('created_by', creatorId())->orderBy('tax_name')->get(['id', 'tax_name', 'rate']),
        ];
    }

    private function invoiceVendors()
    {
        return User::query()
            ->leftJoin('vendors', 'vendors.user_id', '=', 'users.id')
            ->where('users.type', 'vendor')
            ->where('users.created_by', creatorId())
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.preferred_currency_code',
                'vendors.company_name',
                'vendors.contact_person_name'
            )
            ->get();
    }

    private function checkInvoiceAccess(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('manage-any-purchase-invoices')) {
            return true;
        } elseif(Auth::user()->can('manage-own-purchase-invoices')) {
            if($purchaseInvoice->creator_id != Auth::id() && $purchaseInvoice->vendor_id != Auth::id()) {
                return false;
            }
            if($purchaseInvoice->creator_id != Auth::id() && Auth::user()->type == 'vendor' && $purchaseInvoice->status == 'draft') {
                return false;
            }
            return true;
        }
        return false;
    }

    private function projectContractOptions()
    {
        if (!Schema::hasTable('project_contracts')) {
            return collect();
        }

        return ProjectContract::query()
            ->where('created_by', creatorId())
            ->whereHas('project', fn ($query) => $query->accessibleTo(Auth::user()))
            ->whereHas('vendor', fn ($query) => $query->whereNotNull('user_id'))
            ->with(['project:id,name', 'vendor:id,user_id,company_name'])
            ->orderBy('project_id')
            ->orderBy('scope_of_work')
            ->get()
            ->map(fn ($contract) => [
                'id' => $contract->id,
                'vendor_user_id' => $contract->vendor->user_id,
                'type' => $contract->type,
                'scope_of_work' => $contract->scope_of_work,
                'project' => $contract->project,
            ]);
    }
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-purchase-invoices')){
            $visibleInvoices = fn () => PurchaseInvoice::where(function($q) {
                if(Auth::user()->can('manage-any-purchase-invoices')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-purchase-invoices')) {
                    $q->where('creator_id', Auth::id())->orWhere('vendor_id',Auth::id());
                    if(Auth::user()->type == 'vendor') {
                        $q->where('status','!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $query = $visibleInvoices()->with(['vendor', 'vendorDetails', 'items']);

            // Apply filters
            if ($request->vendor_id) {
                $query->where('vendor_id', $request->vendor_id);
            }
            if ($request->warehouse_id) {
                $query->where('warehouse_id', $request->warehouse_id);
            }
            if ($request->status) {
                if ($request->status === 'overdue') {
                    $query->overduePayable();
                } else {
                    $query->where('status', $request->status);
                }
            }
            if ($request->view === 'unpaid') {
                $query->whereIn('status', PurchaseInvoice::PAYABLE_STATUSES)->where('balance_amount', '>', 0);
            } elseif ($request->view === 'paid') {
                $query->where('status', 'paid');
            } elseif ($request->view === 'overdue') {
                $query->overduePayable();
            }
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                        ->orWhere('supplier_invoice_number', 'like', "%{$search}%")
                        ->orWhere('purchase_order_number', 'like', "%{$search}%")
                        ->orWhereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('vendorDetails', function ($vendor) use ($search) {
                            $vendor->where('company_name', 'like', "%{$search}%")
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
        $invoices = $query->paginate($perPage)->through(function (PurchaseInvoice $invoice) {
            $invoice->setAttribute('is_overdue', $invoice->isOverduePayable());

            return $invoice;
        });
        $vendors = $this->invoiceVendors();
        $warehouses = Warehouse::where('is_active', true)->select('id', 'name')->where('created_by', creatorId())->get();

            return Inertia::render('Purchase/Index', [
                'invoices' => $invoices,
                'vendors' => $vendors,
                'warehouses' => $warehouses,
                'summary' => [
                    'total' => $visibleInvoices()->count(),
                    'awaiting' => $visibleInvoices()->whereIn('status', PurchaseInvoice::PAYABLE_STATUSES)->where('balance_amount', '>', 0)->count(),
                    'overdue' => $visibleInvoices()->overduePayable()->count(),
                ],
                'filters' => $request->only(['vendor_id', 'warehouse_id', 'status', 'search', 'date_range', 'view', 'sort', 'direction', 'per_page'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if(Auth::user()->can('create-purchase-invoices')){
            $vendors = $this->invoiceVendors();
            $products = $this->purchaseProducts();

            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Purchase/Create', [
                'vendors' => $vendors,
                'products' => $products,
                'productCatalog' => $this->productCatalog(),
                'billAccounts' => ChartOfAccount::billAccountOptions(creatorId()),
                'warehouses' => $warehouses,
                'projectContracts' => $this->projectContractOptions(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePurchaseInvoiceRequest $request)
    {
        if(Auth::user()->can('create-purchase-invoices')){
            $currencyService = app(CurrencyConversionService::class);
            $lineAmountsAreBase = $request->boolean('line_amounts_are_base_currency');
            $items = $lineAmountsAreBase
                ? $currencyService->lineItemsFromBase($request->items, $request->currency_code, $request->exchange_rate, creatorId())
                : $request->items;
            $totals = $this->calculateTotals($items);
            $currency = $lineAmountsAreBase
                ? $currencyService->transactionValuesFromBase($request->validated(), $totals['total_amount'], $this->calculateTotals($request->items)['total_amount'])
                : $currencyService->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

            $invoice = new PurchaseInvoice();
            $invoice->invoice_date = $request->invoice_date;
            $invoice->supplier_invoice_number = $request->supplier_invoice_number;
            $invoice->purchase_order_number = $request->purchase_order_number;
            $invoice->due_date = $request->due_date;
            $invoice->vendor_id = $request->vendor_id;
            $invoice->project_contract_id = $request->filled('project_contract_id') ? $request->project_contract_id : null;
            $invoice->warehouse_id = $request->filled('warehouse_id') ? $request->warehouse_id : null;
            $invoice->payment_terms = $request->payment_terms;
            $invoice->notes = $request->notes;
            $invoice->currency_code = $currency['currency_code'];
            $invoice->base_currency_code = $currency['base_currency_code'];
            $invoice->exchange_rate = $currency['exchange_rate'];
            $invoice->base_amount = $currency['base_amount'];
            $invoice->subtotal = $totals['subtotal'];
            $invoice->tax_amount = $totals['tax_amount'];
            $invoice->discount_amount = $totals['discount_amount'];
            $invoice->total_amount = $totals['total_amount'];
            $invoice->balance_amount = $totals['total_amount'];
            $invoice->creator_id = Auth::id();
            $invoice->created_by = creatorId();
            app(AuditTrail::class)->created(function () use ($invoice, $items, $request) {
                $invoice->save();

                // Create invoice items
                $this->createInvoiceItems($invoice->id, $items);
                $this->storeAttachments($invoice, $request);

                return $invoice;
            });

            try {
                CreatePurchaseInvoice::dispatch($request, $invoice);
                // Send purchase invoice mail
                if(company_setting('Purchase Invoice') == 'on') {
                    $emailData = [
                        'invoice_number' => $invoice->invoice_number ?? null,
                        'purchase_vendor_name' => $invoice->vendor->name ?? null,
                        'warehouse_name' => $invoice->warehouse->name ?? null,
                        'discount_amount' => $totals['discount_amount'] ?? null,
                        'total_amount' => $totals['total_amount'] ?? null,
                    ];
                   
                    $message = EmailTemplate::sendEmailTemplate('Purchase Invoice', [$invoice->vendor->email], $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('The purchase invoice has been created successfully.'))
                            ->with('error', $message['error']);
                    }
                }
            } catch (\Throwable $th) {
                report($th);

                return redirect()
                    ->route('purchase-invoices.index')
                    ->with('success', __('The purchase invoice has been created successfully.'))
                    ->with('error', __('The purchase invoice was created, but a notification or integration could not be completed.'));
            }

            return redirect()->route('purchase-invoices.index')->with('success', __('The purchase invoice has been created successfully.'));

        }
        else{
            return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function show(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('view-purchase-invoices') && $purchaseInvoice->created_by == creatorId()){
            if(!$this->checkInvoiceAccess($purchaseInvoice)) {
                return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
            }

            $purchaseInvoice->load(['vendor', 'vendorDetails', 'items.product', 'items.taxes', 'items.account:id,account_code,account_name', 'warehouse', 'attachments.uploader', 'statusHistory.actor:id,name']);

            $closedThrough = app(PeriodLock::class)->closedThrough(creatorId());

            return Inertia::render('Purchase/View', [
                'invoice' => $purchaseInvoice,
                'closedThrough' => $closedThrough,
                // A bill of a closed month is cancelled with a debit note; it cannot go back to draft.
                'monthClosed' => $closedThrough !== null && $purchaseInvoice->invoice_date->toDateString() <= $closedThrough,
            ]);
        }
        else{
            return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function edit(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('edit-purchase-invoices') && $purchaseInvoice->created_by == creatorId()){
            if(!$this->checkInvoiceAccess($purchaseInvoice)) {
                return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
            }

            if ($purchaseInvoice->status != 'draft') {
                return redirect()->route('purchase-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }

            $purchaseInvoice->load(['items.taxes', 'attachments.uploader']);

            EditPurchaseInvoice::dispatch($purchaseInvoice);

            $vendors = $this->invoiceVendors();
            $products = $this->purchaseProducts();

            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Purchase/Edit', [
                'invoice' => $purchaseInvoice,
                'vendors' => $vendors,
                'products' => $products,
                'productCatalog' => $this->productCatalog(),
                'billAccounts' => ChartOfAccount::billAccountOptions(creatorId()),
                'warehouses' => $warehouses,
                'projectContracts' => $this->projectContractOptions(),
            ]);
        }
        else{
            return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePurchaseInvoiceRequest $request, PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('edit-purchase-invoices') && $purchaseInvoice->created_by == creatorId()){
            if ($purchaseInvoice->status != 'draft') {
                return redirect()->route('purchase-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }
            $currencyService = app(CurrencyConversionService::class);
            $lineAmountsAreBase = $request->boolean('line_amounts_are_base_currency');
            $items = $lineAmountsAreBase
                ? $currencyService->lineItemsFromBase($request->items, $request->currency_code, $request->exchange_rate, creatorId())
                : $request->items;
            $totals = $this->calculateTotals($items);
            $currency = $lineAmountsAreBase
                ? $currencyService->transactionValuesFromBase($request->validated(), $totals['total_amount'], $this->calculateTotals($request->items)['total_amount'])
                : $currencyService->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

            $purchaseInvoice->invoice_date = $request->invoice_date;
            $purchaseInvoice->supplier_invoice_number = $request->supplier_invoice_number;
            $purchaseInvoice->purchase_order_number = $request->purchase_order_number;
            $purchaseInvoice->due_date = $request->due_date;
            $purchaseInvoice->vendor_id = $request->vendor_id;
            $purchaseInvoice->project_contract_id = $request->filled('project_contract_id') ? $request->project_contract_id : null;
            $purchaseInvoice->warehouse_id = $request->filled('warehouse_id') ? $request->warehouse_id : null;
            $purchaseInvoice->payment_terms = $request->payment_terms;
            $purchaseInvoice->notes = $request->notes;
            $purchaseInvoice->currency_code = $currency['currency_code'];
            $purchaseInvoice->base_currency_code = $currency['base_currency_code'];
            $purchaseInvoice->exchange_rate = $currency['exchange_rate'];
            $purchaseInvoice->base_amount = $currency['base_amount'];
            $purchaseInvoice->subtotal = $totals['subtotal'];
            $purchaseInvoice->tax_amount = $totals['tax_amount'];
            $purchaseInvoice->discount_amount = $totals['discount_amount'];
            $purchaseInvoice->total_amount = $totals['total_amount'];
            $purchaseInvoice->balance_amount = $totals['total_amount'];
            $updated = app(AuditTrail::class)->record($purchaseInvoice, 'changed', function () use ($purchaseInvoice, $items, $request) {
                $purchaseInvoice->save();

                // Delete existing items and recreate
                $purchaseInvoice->items()->delete();
                $this->createInvoiceItems($purchaseInvoice->id, $items);
                $this->storeAttachments($purchaseInvoice, $request);
            }, status: 'draft');
            if ($updated === false) {
                return redirect()->route('purchase-invoices.index')->with('error', __('Cannot update posted invoice.'));
            }

            // Dispatch event for packages to handle their fields
            UpdatePurchaseInvoice::dispatch($request, $purchaseInvoice);

            return redirect()->route('purchase-invoices.index')->with('success', __('The purchase invoice details are updated successfully.'));
        }
        else{
            return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('delete-purchase-invoices')){
            // Only drafts can be deleted: posted, partial, overdue and paid bills stay for the record.
            if ($purchaseInvoice->status !== 'draft') {
                return back()->withErrors(['error' => __('Only draft invoices can be deleted.')]);
            }

            // Dispatch event before deletion
            $deleted = app(AuditTrail::class)->record($purchaseInvoice, 'deleted', function () use ($purchaseInvoice) {
                DestroyPurchaseInvoice::dispatch($purchaseInvoice);

                return $purchaseInvoice->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->withErrors(['error' => __('Only draft invoices can be deleted.')]);
            }
            Storage::disk('public')->deleteDirectory("purchase-invoices/{$purchaseInvoice->id}");

            return redirect()->route('purchase-invoices.index')->with('success', __('The purchase invoice has been deleted.'));
        }
        else{
            return redirect()->route('purchase-invoices.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateTotals($items)
    {
        $subtotal = 0;
        $totalTax = 0;
        $totalDiscount = 0;

        foreach ($items as $item) {
            $amounts = PurchaseInvoiceItem::amounts($item);

            $subtotal += $amounts['subtotal'];
            $totalDiscount += $amounts['discount_amount'];
            $totalTax += $amounts['tax_amount'];
        }

        return [
            'subtotal' => $subtotal,
            'tax_amount' => $totalTax,
            'discount_amount' => $totalDiscount,
            'total_amount' => $subtotal + $totalTax - $totalDiscount
        ];
    }

    private function createInvoiceItems($invoiceId, $items)
    {
        foreach ($items as $itemData) {
            $item = new PurchaseInvoiceItem();
            $item->invoice_id = $invoiceId;
            $item->product_id = $itemData['product_id'] ?? null;
            $item->item_name = $itemData['item_name'] ?? null;
            $item->account_id = $itemData['account_id'] ?? null;
            $item->description = $itemData['description'] ?? null;
            $item->unit = $itemData['unit'] ?? null;
            $item->quantity = $itemData['quantity'];
            $item->unit_price = $itemData['unit_price'];
            $item->discount_type = ($itemData['discount_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
            $item->discount_value = $itemData['discount_value'] ?? 0;
            $item->discount_percentage = $itemData['discount_percentage'] ?? 0;
            $item->tax_percentage = $itemData['tax_percentage'] ?? 0;
            $item->save();

            // Store individual taxes
            if (isset($itemData['taxes']) && is_array($itemData['taxes'])) {
                foreach ($itemData['taxes'] as $tax) {
                    $purchaseInvoiceItemTax = new PurchaseInvoiceItemTax();
                    $purchaseInvoiceItemTax->item_id = $item->id;
                    $purchaseInvoiceItemTax->tax_name = $tax['tax_name'];
                    $purchaseInvoiceItemTax->tax_rate = $tax['tax_rate'] ?? $tax['rate'] ?? 0;
                    $purchaseInvoiceItemTax->save();
                }
            }
        }
    }

    private function storeAttachments(PurchaseInvoice $invoice, Request $request): void
    {
        if (!$request->hasFile('attachments')) {
            return;
        }

        foreach ($request->file('attachments', []) as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            $path = $file->store("purchase-invoices/{$invoice->id}/attachments", 'public');

            $invoice->attachments()->create([
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'file_type' => $file->getClientMimeType(),
                'file_size' => $file->getSize(),
                'uploaded_by' => Auth::id(),
                'created_by' => creatorId(),
            ]);
        }
    }

    public function downloadAttachment(PurchaseInvoice $purchaseInvoice, PurchaseInvoiceAttachment $attachment)
    {
        if(!Auth::user()->can('view-purchase-invoices') || $purchaseInvoice->created_by != creatorId()){
            return back()->with('error', __('Permission denied'));
        }

        if(!$this->checkInvoiceAccess($purchaseInvoice) || $attachment->purchase_invoice_id !== $purchaseInvoice->id) {
            return back()->with('error', __('Permission denied'));
        }

        if (!Storage::disk('public')->exists($attachment->file_path)) {
            return back()->with('error', __('Attachment file not found.'));
        }

        return Storage::disk('public')->download($attachment->file_path, $attachment->file_name);
    }

    public function destroyAttachment(PurchaseInvoice $purchaseInvoice, PurchaseInvoiceAttachment $attachment)
    {
        if(!Auth::user()->can('edit-purchase-invoices') || $purchaseInvoice->created_by != creatorId()){
            return back()->with('error', __('Permission denied'));
        }

        if(!$this->checkInvoiceAccess($purchaseInvoice) || $attachment->purchase_invoice_id !== $purchaseInvoice->id) {
            return back()->with('error', __('Permission denied'));
        }

        if ($purchaseInvoice->status !== 'draft') {
            return back()->with('error', __('Attachments can only be deleted while the purchase invoice is in draft status.'));
        }

        $attachment->delete();

        return back()->with('success', __('Attachment deleted successfully.'));
    }

    public function post(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('post-purchase-invoices')){
        try {
            app(AuditTrail::class)->record($purchaseInvoice, 'posted', function () use ($purchaseInvoice) {
                $lockedInvoice = PurchaseInvoice::whereKey($purchaseInvoice->id)->lockForUpdate()->firstOrFail();
                if ($lockedInvoice->status !== 'draft') {
                    throw new \RuntimeException(__('Only draft invoices can be posted.'));
                }
                PostPurchaseInvoice::dispatch($lockedInvoice);
                $lockedInvoice->update(['status' => 'posted']);
                InvoiceStatusHistory::create([
                    'document_type' => 'purchase_invoice',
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

        return back()->with('success', __('The purchase invoice has been posted successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function cancel(CancelInvoiceRequest $request, PurchaseInvoice $purchaseInvoice, InvoiceCancellationService $service)
    {
        if (!Auth::user()->can('revert-purchase-invoices-to-draft') || $purchaseInvoice->created_by != creatorId() || !$this->checkInvoiceAccess($purchaseInvoice)) {
            return back()->with('error', __('Permission denied'));
        }

        try {
            $note = $service->purchase($purchaseInvoice, $request->validated('reason'), $request->validated('date'));
        } catch (\Throwable $th) {
            report($th);

            return back()->with('error', $th instanceof \Illuminate\Database\QueryException ? __('The bill could not be cancelled.') : $th->getMessage());
        }

        return redirect()->route('purchase-invoices.show', $purchaseInvoice)
            ->with('success', __('The bill was cancelled with debit note :number.', ['number' => $note->debit_note_number]));
    }

    public function revertToDraft(RevertInvoiceToDraftRequest $request, PurchaseInvoice $purchaseInvoice, InvoiceReversionService $service)
    {
        if (!Auth::user()->can('revert-purchase-invoices-to-draft')) {
            return back()->with('error', __('Permission denied'));
        }

        try {
            $service->purchase($purchaseInvoice, $request->validated('reason'));
        } catch (\Throwable $th) {
            report($th);
            return back()->with('error', $th->getMessage());
        }

        return redirect()->route('purchase-invoices.edit', $purchaseInvoice)
            ->with('success', __('The purchase invoice was reverted to draft. Its accounting and stock effects were reversed.'));
    }

    public function print(PurchaseInvoice $purchaseInvoice)
    {
        if(Auth::user()->can('download-purchase-invoices') && $purchaseInvoice->created_by == creatorId() && $this->checkInvoiceAccess($purchaseInvoice)){
            $purchaseInvoice->load(['vendor', 'vendorDetails', 'items.product', 'items.taxes', 'warehouse']);

            return Inertia::render('Purchase/Print', [
                'invoice' => $purchaseInvoice
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
