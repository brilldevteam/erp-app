<?php

namespace Workdo\Quotation\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use Workdo\Quotation\Models\SalesQuotation;
use Workdo\Quotation\Models\SalesQuotationItem;
use Workdo\Quotation\Models\SalesQuotationItemTax;
use Workdo\Quotation\Http\Requests\StoreQuotationRequest;
use Workdo\Quotation\Http\Requests\UpdateQuotationRequest;
use App\Models\User;
use App\Models\Warehouse;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use App\Models\SalesInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Quotation\Events\AcceptSalesQuotation;
use Workdo\Quotation\Events\CreateQuotation;
use Workdo\Quotation\Events\UpdateQuotation;
use Workdo\Quotation\Events\DestroyQuotation;
use Workdo\Quotation\Events\RejectSalesQuotation;
use Workdo\Quotation\Events\SentSalesQuotation;
use Workdo\Account\Models\Customer;
use App\Models\DocumentTemplate;
use App\Support\SalesItemTypes;
use App\Services\DocumentTemplates\DocumentTemplateService;

class QuotationController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-quotations')) {
            $visibleQuotations = fn () => SalesQuotation::where(function ($q) {
                if (Auth::user()->can('manage-any-quotations')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-quotations')) {
                    $q->where('creator_id', Auth::id())->orWhere('customer_id', Auth::id());
                    if (Auth::user()->type == 'client') {
                        $q->where('status', '!=', 'draft');
                    }
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            $query = $visibleQuotations()->with(['customer:id,name,email', 'salesperson:id,name', 'items']);

              // Apply filters
            if ($request->customer_id) {
                $query->where('customer_id', $request->customer_id);
            }
            if ($request->status === 'converted') {
                $query->where('converted_to_invoice', true);
            } elseif ($request->status) {
                $query->where('status', $request->status);
            }
            if (in_array($request->view, ['product', 'service'], true)) {
                $query->ofType($request->view);
            } elseif ($request->view === 'overdue') {
                $query->overdue();
            }
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('quotation_number', 'like', "%{$search}%")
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
                    $query->whereBetween('quotation_date', [$dates[0], $dates[1]]);
                }
            }

              // Apply sorting
            $sortField     = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';

            $allowedSortFields = ['quotation_number', 'quotation_date', 'due_date', 'subtotal', 'tax_amount', 'total_amount', 'status', 'created_at'];
            if (!in_array($sortField, $allowedSortFields) || empty($sortField)) {
                $sortField = 'created_at';
            }

            $board = $request->view === 'board' ? $this->boardColumns(clone $query) : null;

            // Imported quotations share timestamps, so the id keeps page order stable.
            $query->orderBy($sortField, $sortDirection)->orderBy('id', 'desc');

            $perPage    = in_array((int) $request->get('per_page'), [10, 25, 50, 100], true) ? (int) $request->get('per_page') : 10;
            $quotations = $query->paginate($perPage)->through(function (SalesQuotation $quotation) {
                $quotation->setAttribute('catalog_type', $quotation->resolvedType());
                $quotation->setAttribute('is_overdue', $quotation->isOverdue());

                return $quotation;
            });
            // Only people who manage customers may see the list of all of them.
            $customers  = Auth::user()->can('manage-users') ? $this->quotationCustomers() : [];

            return Inertia::render('Quotation/Quotations/Index', [
                'quotations' => $quotations,
                'customers'  => $customers,
                'board'      => $board,
                'summary'    => [
                    'total' => $visibleQuotations()->count(),
                    'awaiting' => $visibleQuotations()->where('status', 'sent')->where('converted_to_invoice', false)->count(),
                    'overdue' => $visibleQuotations()->overdue()->count(),
                ],
                'filters'    => $request->only(['customer_id', 'status', 'search', 'date_range', 'view', 'sort', 'direction', 'per_page'])
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /** Open quotations by status, the newest ten of each. Converted ones are finished and not on the board. */
    private function boardColumns($query): array
    {
        return collect(['draft', 'sent', 'accepted', 'rejected'])->map(function (string $status) use ($query) {
            $column = (clone $query)->where('status', $status)->where('converted_to_invoice', false);

            return [
                'status'     => $status,
                'count'      => (clone $column)->count(),
                'total'      => (float) (clone $column)->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(base_amount, total_amount)')),
                'quotations' => (clone $column)->orderBy('created_at', 'desc')->orderBy('id', 'desc')->limit(10)->get()
                    ->each(fn (SalesQuotation $quotation) => $quotation->setAttribute('is_overdue', $quotation->isOverdue())),
            ];
        })->all();
    }

    public function create(Request $request)
    {
        if (Auth::user()->can('create-quotations')) {
            // Service-only staff land on the service form, and the other way round.
            $type = $request->query('type') === 'service' ? 'service' : 'product';
            if (!SalesItemTypes::allows(Auth::user(), $type)) {
                return redirect()->route('quotations.create', ['type' => SalesItemTypes::allowed(Auth::user())[0]] + $request->query());
            }

            $customers  = $this->quotationCustomers();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();
            return Inertia::render('Quotation/Quotations/Create', [
                'quotationType' => $type,
                'customers'  => $customers,
                'warehouses' => $warehouses,
                'documentTemplates' => $this->activeTemplates(DocumentTemplate::TYPE_QUOTATION),
                'productCatalog' => $this->productCatalog(),
                'salespersons' => \Workdo\Quotation\Models\QuotationSalesperson::where('created_by', creatorId())->orderBy('name')->get(['id', 'name', 'email', 'is_active']),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreQuotationRequest $request)
    {
        if (Auth::user()->can('create-quotations')) {
            $totals = $this->calculateTotals($request->items);
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

            $quotation = app(AuditTrail::class)->created(function () use ($request, $totals, $currency) {
            $quotation                  = new SalesQuotation();
            $quotation->type            = $request->type;
            $quotation->quotation_date  = $request->invoice_date;
            $quotation->document_template_id = app(DocumentTemplateService::class)
                ->resolveForDocument(DocumentTemplate::TYPE_QUOTATION, creatorId(), $request->document_template_id)
                ->id;
            $quotation->due_date        = $request->due_date;
            $quotation->customer_id     = $request->customer_id;
            $quotation->salesperson_id  = $request->filled('salesperson_id') ? $request->salesperson_id : null;
            $quotation->warehouse_id    = $request->filled('warehouse_id') ? $request->warehouse_id : null;
            $quotation->payment_terms   = $request->payment_terms;
            $quotation->subject         = $request->subject;
            $quotation->notes           = $request->notes;
            $quotation->terms           = $request->terms;
            $quotation->currency_code   = $currency['currency_code'];
            $quotation->exchange_rate   = $currency['exchange_rate'];
            $quotation->base_amount     = $currency['base_amount'];
            $quotation->subtotal        = $totals['subtotal'];
            $quotation->tax_amount      = $totals['tax_amount'];
            $quotation->discount_amount = $totals['discount_amount'];
            $quotation->total_amount    = $totals['total_amount'];
            $quotation->creator_id      = Auth::id();
            $quotation->created_by      = creatorId();
            $quotation->save();

              // Create quotation items
            $this->createQuotationItems($quotation->id, $request->items);
            return $quotation;
            });

            try {
                CreateQuotation::dispatch($request, $quotation);
            } catch (\Throwable $th) {
                return back()->with('error', $th->getMessage());
            }

            return redirect()->route('quotations.index')->with('success', __('The quotation has been created successfully.'));
        } else {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
    }



    public function show(SalesQuotation $quotation)
    {
        if (Auth::user()->can('view-quotations')) {
            if (!$this->canAccessQuotation($quotation)) {
                return redirect()->route('quotations.index')->with('error', __('Access denied'));
            }

            $quotation->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'warehouse', 'parentQuotation', 'invoice']);

            return Inertia::render('Quotation/Quotations/View', [
                'quotation' => $this->withoutPrivateFields($quotation)
            ]);
        } else {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
    }

    public function edit(Request $request, SalesQuotation $quotation)
    {
        if (Auth::user()->can('edit-quotations')) {
            if (!$this->canAccessQuotation($quotation)) {
                return redirect()->route('quotations.index')->with('error', __('Access denied'));
            }

            $isCreatingRevision = $request->boolean('revision')
                && $quotation->status !== 'draft'
                && Auth::user()->can('create-quotations-revision');

            if ($quotation->status != 'draft' && !$isCreatingRevision) {
                return redirect()->route('quotations.index')->with('error', __('Cannot update sent quotation.'));
            }

            $quotation->load(['items.taxes']);
            $customers  = $this->quotationCustomers();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Quotation/Quotations/Edit', [
                'quotation'  => $quotation,
                'isCreatingRevision' => $isCreatingRevision,
                'quotationType' => $quotation->resolvedType(),
                'customers'  => $customers,
                'warehouses' => $warehouses,
                'documentTemplates' => $this->activeTemplates(DocumentTemplate::TYPE_QUOTATION),
                'productCatalog' => $this->productCatalog(),
                'salespersons' => \Workdo\Quotation\Models\QuotationSalesperson::where('created_by', creatorId())->orderBy('name')->get(['id', 'name', 'email', 'is_active']),
            ]);
        } else {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateQuotationRequest $request, SalesQuotation $quotation)
    {
        if (Auth::user()->can('edit-quotations') && $this->canAccessQuotation($quotation)) {
            if ($request->boolean('is_creating_revision')) {
                return $this->storeRevision($request, $quotation);
            }

            if ($quotation->status != 'draft') {
                return redirect()->route('quotations.index')->with('error', __('Cannot update sent quotation.'));
            }

            $totals = $this->calculateTotals($request->items);
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

            $saved = app(AuditTrail::class)->record($quotation, 'changed', function () use ($request, $quotation, $totals, $currency) {
            $this->fillQuotation($quotation, $request, $totals, $currency);
            $quotation->save();

            $quotation->items()->delete();
            $this->createQuotationItems($quotation->id, $request->items);

            }, status: 'draft');
            if ($saved === false) {
                return redirect()->route('quotations.index')->with('error', __('Cannot update sent quotation.'));
            }

            UpdateQuotation::dispatch($request, $quotation);

            return redirect()->route('quotations.index')->with('success', __('The quotation details are updated successfully.'));
        } else {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
    }

    /** A new version is saved only when the form is submitted, so "Cancel" leaves nothing behind. */
    private function storeRevision(UpdateQuotationRequest $request, SalesQuotation $quotation)
    {
        if (!Auth::user()->can('create-quotations-revision')) {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
        if ($quotation->status === 'draft') {
            return redirect()->route('quotations.index')->with('error', __('Cannot create version of draft quotation.'));
        }

        $totals = $this->calculateTotals($request->items);
        $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues([...$request->validated(), 'total_amount' => $totals['total_amount']], 'total_amount');

        $revision = app(AuditTrail::class)->created(function () use ($request, $quotation, $totals, $currency) {
            $revision = new SalesQuotation();
            $revision->type                = $quotation->type;
            $revision->parent_quotation_id = $quotation->id;
            $revision->revision_number     = $quotation->revision_number + 1;
            $revision->status              = 'draft';
            $revision->creator_id          = Auth::id();
            $revision->created_by          = creatorId();
            $this->fillQuotation($revision, $request, $totals, $currency);
            $revision->save();

            $this->createQuotationItems($revision->id, $request->items);

            return $revision;
        });

        try {
            CreateQuotation::dispatch($request, $revision);
        } catch (\Throwable $th) {
            return redirect()->route('quotations.index')->with('error', $th->getMessage());
        }

        return redirect()->route('quotations.index')->with('success', __('New quotation version created successfully.'));
    }

    /** The fields a person fills in on the form; used for an edit and for a new version. */
    private function fillQuotation(SalesQuotation $quotation, UpdateQuotationRequest $request, array $totals, array $currency): void
    {
        $quotation->quotation_date  = $request->invoice_date;
        $quotation->due_date        = $request->due_date;
        $quotation->customer_id     = $request->customer_id;
        $quotation->salesperson_id  = $request->filled('salesperson_id') ? $request->salesperson_id : null;
        $quotation->document_template_id = app(DocumentTemplateService::class)
            ->resolveForDocument(DocumentTemplate::TYPE_QUOTATION, creatorId(), $request->document_template_id)
            ->id;
        $quotation->warehouse_id    = $request->filled('warehouse_id') ? $request->warehouse_id : null;
        $quotation->payment_terms   = $request->payment_terms;
        $quotation->subject         = $request->subject;
        $quotation->notes           = $request->notes;
        $quotation->terms           = $request->terms;
        $quotation->currency_code   = $currency['currency_code'];
        $quotation->exchange_rate   = $currency['exchange_rate'];
        $quotation->base_amount     = $currency['base_amount'];
        $quotation->subtotal        = $totals['subtotal'];
        $quotation->tax_amount      = $totals['tax_amount'];
        $quotation->discount_amount = $totals['discount_amount'];
        $quotation->total_amount    = $totals['total_amount'];
    }

    public function destroy(SalesQuotation $quotation)
    {
        if (Auth::user()->can('delete-quotations') && $this->canAccessQuotation($quotation)) {
            if ($quotation->status !== 'draft' || $quotation->converted_to_invoice) {
                return back()->with('error', __('Only draft quotations can be deleted.'));
            }

            $deleted = app(AuditTrail::class)->record($quotation, 'deleted', function () use ($quotation) {
                // The quotation is locked now: an invoice could have been made from it a moment ago.
                if ($quotation->refresh()->converted_to_invoice) {
                    return false;
                }
                DestroyQuotation::dispatch($quotation);

                return $quotation->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Only draft quotations can be deleted.'));
            }

            return redirect()->route('quotations.index')->with('success', __('The quotation has been deleted.'));
        } else {
            return redirect()->route('quotations.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateTotals($items)
    {
        return \App\Services\SalesLineAmounts::totals($items);
    }

    private function createQuotationItems($quotationId, $items)
    {
        foreach ($items as $itemData) {
            $item                      = new SalesQuotationItem();
            $item->quotation_id        = $quotationId;
            $item->product_id          = $itemData['product_id'] ?? null;
            $item->item_name           = $itemData['item_name'] ?? null;
            $item->description = $itemData['description'] ?? '';
            $item->discount_type = $itemData['discount_type'] ?? 'percentage';
            $item->discount_value = $itemData['discount_value'] ?? 0;
            $item->quantity            = $itemData['quantity'];
            $item->unit_price          = $itemData['unit_price'];
            $item->discount_percentage = $itemData['discount_percentage'] ?? 0;
            $item->tax_percentage      = $itemData['tax_percentage'] ?? 0;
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
                    $quotationItemTax           = new SalesQuotationItemTax();
                    $quotationItemTax->item_id  = $item->id;
                    $quotationItemTax->tax_name = $tax['tax_name'];
                    $quotationItemTax->tax_rate = $tax['tax_rate'] ?? $tax['rate'] ?? 0;
                    $quotationItemTax->save();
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
            ->get(['id', 'name', 'is_default', 'terms', 'notes']);
    }

    private function quotationCustomers()
    {
        return Customer::query()
            ->join('users', 'users.id', '=', 'customers.user_id')
            ->where('customers.created_by', creatorId())
            ->where('users.type', 'client')
            ->orderBy('customers.company_name')
            ->get([
                'users.id',
                'users.name as user_name',
                'customers.company_name',
                'customers.contact_person_name',
                'customers.contact_person_email',
            ])
            ->map(fn ($customer) => [
                'id' => $customer->id,
                'name' => $customer->company_name ?: ($customer->contact_person_name ?: $customer->user_name),
                'email' => $customer->contact_person_email ?: null,
            ]);
    }

    private function productCatalog(): array
    {
        $canUseCatalog = Auth::user()->can('manage-product-service-item')
            || Auth::user()->can('view-product-service-item')
            || Auth::user()->can('create-product-service-item')
            || Auth::user()->can('manage-products')
            || Auth::user()->can('manage-services')
            || Auth::user()->can('view-products')
            || Auth::user()->can('view-services');

        return [
            'categories' => $canUseCatalog ? ProductServiceCategory::where('created_by', creatorId())->orderBy('name')->get(['id', 'name']) : [],
            'units' => $canUseCatalog ? ProductServiceUnit::where('created_by', creatorId())->orderBy('unit_name')->get(['id', 'unit_name']) : [],
            'taxes' => ProductServiceTax::where('created_by', creatorId())->orderBy('tax_name')->get(['id', 'tax_name', 'rate']),
        ];
    }

    public function sent(SalesQuotation $quotation)
    {
        if (Auth::user()->can('sent-quotations') && $this->canAccessQuotation($quotation)) {
            if ($quotation->status !== 'draft') {
                return back()->with('error', __('Only draft quotations can be sent.'));
            }
            $saved = app(AuditTrail::class)->record($quotation, 'sent', function () use ($quotation) {
                SentSalesQuotation::dispatch($quotation);

                return $quotation->update(['status' => 'sent']);
            }, status: 'draft');
            if ($saved === false) {
                return back()->with('error', __('Only draft quotations can be sent.'));
            }

            return back()->with('success', __('The quotation has been sent successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function approve(SalesQuotation $quotation)
    {
        if (Auth::user()->can('approve-quotations') && $this->canAccessQuotation($quotation)) {
            if ($quotation->status !== 'sent') {
                return back()->with('error', __('Only sent quotations can be approved.'));
            }
            $saved = app(AuditTrail::class)->record($quotation, 'accepted', function () use ($quotation) {
                AcceptSalesQuotation::dispatch($quotation);

                return $quotation->update(['status' => 'accepted']);
            }, status: 'sent');
            if ($saved === false) {
                return back()->with('error', __('Only sent quotations can be approved.'));
            }

            return back()->with('success', __('The quotation has been approved successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function reject(SalesQuotation $quotation)
    {
        if (Auth::user()->can('reject-quotations') && $this->canAccessQuotation($quotation)) {
            if ($quotation->status !== 'sent') {
                return back()->with('error', __('Only sent quotations can be rejected.'));
            }
            $saved = app(AuditTrail::class)->record($quotation, 'rejected', function () use ($quotation) {
                RejectSalesQuotation::dispatch($quotation);

                return $quotation->update(['status' => 'rejected']);
            }, status: 'sent');
            if ($saved === false) {
                return back()->with('error', __('Only sent quotations can be rejected.'));
            }

            return back()->with('success', __('The quotation has been rejected successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function print(SalesQuotation $quotation)
    {
        if (Auth::user()->can('print-quotations') && $this->canAccessQuotation($quotation)) {
            $quotation->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'warehouse']);
            $templateService = app(DocumentTemplateService::class);
            $template = $templateService->resolveForDocument(
                DocumentTemplate::TYPE_QUOTATION,
                creatorId(),
                $quotation->document_template_id
            );

            return Inertia::render('Quotation/Quotations/Print', [
                'templateDocument' => $templateService->documentFromModel(DocumentTemplate::TYPE_QUOTATION, $quotation, $template),
                'documentTemplate' => $template,
                'quotation' => $this->withoutPrivateFields($quotation),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function createRevision(SalesQuotation $quotation)
    {
        if (Auth::user()->can('create-quotations-revision') && $this->canAccessQuotation($quotation)) {
            if ($quotation->status === 'draft') {
                return back()->with('error', __('Cannot create version of draft quotation.'));
            }

            return redirect()->route('quotations.edit', ['quotation' => $quotation->id, 'revision' => 1]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function duplicate(SalesQuotation $quotation)
    {
        if (Auth::user()->can('duplicate-quotations') && $this->canAccessQuotation($quotation)) {
            $quotation->load(['items.taxes']);

            if (!SalesItemTypes::allows(Auth::user(), $quotation->resolvedType())) {
                return back()->with('error', __('Permission denied'));
            }

            // Create duplicate
            app(AuditTrail::class)->created(function () use ($quotation) {
                $duplicate = $quotation->replicate();
                $duplicate->status = 'draft';
                $duplicate->converted_to_invoice = false;
                $duplicate->invoice_id = null;
                $duplicate->quotation_number = null; // Will be auto-generated
                $duplicate->parent_quotation_id = null;
                $duplicate->revision_number = 1;
                $duplicate->creator_id = Auth::id();
                $duplicate->save();

                // Copy items
                foreach ($quotation->items as $item) {
                    $newItem = $item->replicate();
                    $newItem->quotation_id = $duplicate->id;
                    $newItem->save();

                    // Copy taxes
                    foreach ($item->taxes as $tax) {
                        $newTax = $tax->replicate();
                        $newTax->item_id = $newItem->id;
                        $newTax->save();
                    }
                }

                return $duplicate;
            });

            return back()->with('success', __('Quotation duplicated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function convertToInvoice(SalesQuotation $quotation)
    {
        if (
            !Auth::user()->can('convert-to-invoice-quotations')
            || !Auth::user()->can('create-sales-invoices')
            || !$this->canAccessQuotation($quotation)
        ) {
            return back()->with('error', __('Permission denied'));
        }

        if ($quotation->converted_to_invoice || $quotation->invoice_id) {
            return back()->with('error', __('This quotation has already been converted to invoice.'));
        }

        if (!$quotation->canConvertToInvoice()) {
            return back()->with('error', __('This quotation cannot be converted to invoice.'));
        }

        $quotation->load(['customer', 'warehouse', 'items.product', 'items.taxes']);

        if (!$quotation->customer) {
            return back()->with('error', __('A customer is required before converting this quotation.'));
        }

        if ($quotation->items->isEmpty()) {
            return back()->with('error', __('At least one line item is required before converting this quotation.'));
        }

        $type = $quotation->invoiceType();

        $customers = $this->quotationCustomers();
        $warehouses = Warehouse::where('is_active', true)
            ->select('id', 'name', 'address')
            ->where('created_by', creatorId())
            ->get();

        return Inertia::render('Sales/Create', [
            'customers' => $customers,
            'salespersons' => \Workdo\Quotation\Models\QuotationSalesperson::where('created_by', creatorId())
                ->where(fn ($query) => $query->where('is_active', true)->when($quotation->salesperson_id, fn ($query) => $query->orWhere('id', $quotation->salesperson_id)))
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
            'warehouses' => $warehouses,
            'documentTemplates' => $this->activeTemplates(DocumentTemplate::TYPE_INVOICE),
            'productCatalog' => $this->productCatalog(),
            'revenueAccounts' => \Workdo\Account\Models\ChartOfAccount::salesRevenueOptions(creatorId())
                ->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
            'taxes' => ProductServiceTax::where('created_by', creatorId())->orderBy('tax_name')->get(['id', 'tax_name', 'rate']),
            'initialProducts' => $quotation->items
                ->filter(fn ($item) => $item->product)
                ->unique('product_id')
                ->map(fn ($item) => [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'sku' => $item->product->sku,
                    'description' => \App\Services\SalesLineAmounts::description($item->product->long_description ?: $item->product->description),
                    'sale_price' => (float) $item->product->sale_price,
                    'unit' => $item->product->unit,
                    'type' => $item->product->type,
                    'taxes' => $item->taxes->map(fn ($tax) => [
                        'id' => $tax->id,
                        'tax_name' => $tax->tax_name,
                        'rate' => (float) $tax->tax_rate,
                    ])->values(),
                ])
                ->values(),
            'initialInvoice' => [
                'invoice_number' => SalesInvoice::generateInvoiceNumber(),
                'quotation_id' => $quotation->id,
                'quotation_number' => $quotation->quotation_number,
                'quotation_date' => $quotation->quotation_date->format('Y-m-d'),
                'invoice_date' => $quotation->quotation_date->format('Y-m-d'),
                'due_date' => $quotation->due_date->format('Y-m-d'),
                'customer_id' => (string) $quotation->customer_id,
                'salesperson_id' => $quotation->salesperson_id ? (string) $quotation->salesperson_id : '',
                'warehouse_id' => $type === 'product' && $quotation->warehouse_id
                    ? (string) $quotation->warehouse_id
                    : '',
                'type' => $type,
                'payment_terms' => $quotation->payment_terms ?? '',
                'subject' => $quotation->subject ?? '',
                'notes' => $quotation->notes ?? '',
                'items' => $quotation->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'item_name' => $item->item_name,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'description' => $item->description ?? '',
                    'discount_type' => $item->discount_type ?? 'percentage',
                    'discount_value' => (float) $item->discount_value,
                    'discount_percentage' => (float) $item->discount_percentage,
                    'discount_amount' => (float) $item->discount_amount,
                    'tax_percentage' => (float) $item->tax_percentage,
                    'tax_amount' => (float) $item->tax_amount,
                    'total_amount' => (float) $item->total_amount,
                    'taxes' => $item->taxes->map(fn ($tax) => [
                        'tax_name' => $tax->tax_name,
                        'tax_rate' => (float) $tax->tax_rate,
                    ])->values(),
                ])->values(),
            ],
        ]);
    }

    /** The customer sees this page too: no cost prices, no whole user or invoice records. */
    private function withoutPrivateFields(SalesQuotation $quotation): SalesQuotation
    {
        $quotation->customer?->setVisible(['id', 'name', 'email']);
        $quotation->customerDetails?->makeHidden(['notes']);
        $quotation->warehouse?->setVisible(['id', 'name']);
        $quotation->items->each(fn ($item) => $item->product?->setVisible(['id', 'name', 'sku', 'description', 'type']));
        if ($quotation->relationLoaded('parentQuotation')) {
            $quotation->parentQuotation?->setVisible(['id', 'quotation_number']);
        }
        if ($quotation->relationLoaded('invoice')) {
            $quotation->invoice?->setVisible(['id', 'invoice_number']);
        }

        return $quotation;
    }

    private function canAccessQuotation(SalesQuotation $quotation)
    {
        if (Auth::user()->can('manage-any-quotations')) {
            return $quotation->created_by == creatorId();
        } elseif (Auth::user()->can('manage-own-quotations')) {
            if ($quotation->created_by != creatorId() || (Auth::user()->type === 'client' && $quotation->status === 'draft')) {
                return false;
            }

            return $quotation->creator_id == Auth::id() || $quotation->customer_id == Auth::id();
        } else {
            return false;
        }
    }

    public function getWarehouseProducts(Request $request)
    {
        $canEditQuotation = Auth::user()->can('create-quotations') || Auth::user()->can('edit-quotations');
        $canBrowseProducts = Auth::user()->can('manage-product-service-item') || Auth::user()->can('view-product-service-item');

        if ($canEditQuotation && $canBrowseProducts) {
            $validated = $request->validate([
                'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
                'type' => ['nullable', 'in:product,service'],
            ]);
            $warehouseId = $validated['warehouse_id'] ?? null;
            $catalogType = $validated['type'] ?? null;

            if ($warehouseId) {
                $warehouseExists = Warehouse::where('id', $warehouseId)
                    ->where('created_by', creatorId())
                    ->exists();

                if (!$warehouseExists) {
                    return response()->json([], 404);
                }
            }

            $productsQuery = ProductServiceItem::select('id', 'name', 'sku', 'description', 'long_description', 'sale_price', 'tax_ids', 'unit', 'type', 'category_id')
                ->where('is_active', true)
                ->where('created_by', creatorId())
                ->when($catalogType === 'service', fn ($query) => $query->where('type', 'service'))
                ->when($catalogType === 'product', fn ($query) => $query->where('type', '!=', 'service'))
                ->with(['category:id,name', 'unitRelation:id,unit_name']);

            if ($warehouseId) {
                $productsQuery
                    ->where(function ($query) use ($warehouseId) {
                        $query->where('type', 'service')
                            ->orWhereHas('warehouseStocks', function ($stockQuery) use ($warehouseId) {
                                $stockQuery->where('warehouse_id', $warehouseId)
                                    ->where('quantity', '>', 0);
                            });
                    })
                    ->with(['warehouseStocks' => function ($q) use ($warehouseId) {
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
                        'id'             => $product->id,
                        'name'           => $product->name,
                        'sku'            => $product->sku,
                        'description' => \App\Services\SalesLineAmounts::description($product->long_description ?: $product->description),
                        'sale_price'     => $product->sale_price,
                        'unit'           => $product->unit,
                        'unit_name'      => $product->unitRelation?->unit_name,
                        'type'           => $product->type,
                        'category_id'    => $product->category_id,
                        'category_name'  => $product->category?->name,
                        'taxes'          => $product->taxes->map(function ($tax) {
                            return [
                                'id'       => $tax->id,
                                'tax_name' => $tax->tax_name,
                                'rate'     => $tax->rate
                            ];
                        })
                    ];

                    if ($warehouseId) {
                        $stock = $product->warehouseStocks->first();
                        $productData['stock_quantity'] = $stock ? $stock->quantity : 0;
                    } elseif ($product->type !== 'service') {
                        $productData['stock_quantity'] = $product->warehouseStocks->sum('quantity');
                    }

                    return $productData;
                });
            return response()->json($products);
        } else {
            return response()->json([], 403);
        }
    }
}
