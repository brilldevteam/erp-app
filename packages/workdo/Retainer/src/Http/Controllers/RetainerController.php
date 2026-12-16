<?php

namespace Workdo\Retainer\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Http\Controllers\Controller;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\SalesRetainerItem;
use Workdo\Retainer\Models\SalesRetainerItemTax;
use Workdo\Retainer\Http\Requests\StoreRetainerRequest;
use Workdo\Retainer\Http\Requests\UpdateRetainerRequest;
use App\Models\User;
use App\Models\Warehouse;
use Workdo\ProductService\Models\ProductServiceItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Retainer\Events\CreateRetainer;
use Workdo\Retainer\Events\UpdateRetainer;
use Workdo\Retainer\Events\DestroyRetainer;
use Workdo\Retainer\Events\SentSalesRetainer;
use Workdo\Retainer\Events\AcceptSalesRetainer;
use Workdo\Retainer\Events\RejectSalesRetainer;
use Workdo\Retainer\Events\ConvertSalesRetainer;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesInvoiceItemTax;

class RetainerController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-retainer')) {
            $baseQuery = SalesRetainer::with(['customer:id,name,avatar'])->withCount('items')
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-retainer')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-retainer')) {
                        $q->where('creator_id', Auth::id())->orWhere('customer_id', Auth::id());
                        if (Auth::user()->type == 'client') {
                            $q->where('status', '!=', 'draft');
                        }
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

            // Apply filters that affect both the list and the stats
            if ($request->customer_id) {
                $baseQuery->where('customer_id', $request->customer_id);
            }
            if ($request->search) {
                $search = trim((string) $request->search);
                $baseQuery->where(function ($q) use ($search) {
                    $q->where('retainer_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('customerDetails', function ($customer) use ($search) {
                            $customer->where('company_name', 'like', "%{$search}%")
                                ->orWhere('contact_person_name', 'like', "%{$search}%");
                        });
                });
            }
            if ($request->date_range) {
                $dates = explode(' - ', (string) $request->date_range);
                if (count($dates) === 2 && strtotime($dates[0]) && strtotime($dates[1])) {
                    $baseQuery->whereBetween('retainer_date', [date('Y-m-d', strtotime($dates[0])), date('Y-m-d', strtotime($dates[1]))]);
                }
            }

            // Breakdown by status (ignores the status filter itself so the cards stay usable as quick filters)
            $statusBreakdown = (clone $baseQuery)->toBase()
                ->select('status', DB::raw('COUNT(*) as count'), DB::raw('SUM(total_amount) as total'))
                ->groupBy('status')
                ->get()
                ->keyBy('status');

            // Money is still expected. Drafts, rejected, paid and converted retainers are never overdue.
            $overdue = fn ($query) => $query->whereDate('due_date', '<', today())->whereIn('status', ['sent', 'accepted', 'partial']);

            $stats = [
                'total_count' => (clone $baseQuery)->count(),
                'total_value' => (clone $baseQuery)->sum('total_amount'),
                'overdue_count' => $overdue(clone $baseQuery)->count(),
            ];
            foreach (['draft', 'sent', 'accepted', 'paid', 'rejected'] as $status) {
                $stats["{$status}_count"] = (int) ($statusBreakdown[$status]->count ?? 0);
                $stats["{$status}_value"] = $statusBreakdown[$status]->total ?? 0;
            }

            $query = clone $baseQuery;
            if ($request->status) {
                if ($request->status === 'overdue') {
                    $overdue($query);
                } else {
                    $query->where('status', $request->status);
                }
            }

            $sortField     = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction') === 'asc' ? 'asc' : 'desc';

            $allowedSortFields = ['retainer_number', 'retainer_date', 'due_date', 'subtotal', 'tax_amount', 'total_amount', 'status', 'created_at'];
            if (!in_array($sortField, $allowedSortFields) || empty($sortField)) {
                $sortField = 'created_at';
            }

            $query->orderBy($sortField, $sortDirection);

            $perPage   = min(100, max(1, (int) $request->get('per_page', 10)));
            $retainers = $query->paginate($perPage)->withQueryString();
            // The customer filter is shown only to people who manage users.
            $customers = Auth::user()->can('manage-users')
                ? User::where('type', 'client')->select('id', 'name')->where('created_by', creatorId())->get()
                : [];

            return Inertia::render('Retainer/Retainers/Index', [
                'retainers' => $retainers,
                'customers' => $customers,
                'filters'   => $request->only(['customer_id', 'status', 'search', 'date_range']),
                'stats'     => $stats,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if (Auth::user()->can('create-retainer')) {
            $customers  = User::where('type', 'client')->select('id', 'name', 'email')->where('created_by', creatorId())->get();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Retainer/Retainers/Create', [
                'customers'  => $customers,
                'warehouses' => $warehouses
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreRetainerRequest $request)
    {
        if (Auth::user()->can('create-retainer')) {
            $totals = $this->calculateTotals($request->items);

            $retainer                  = new SalesRetainer();
            $retainer->retainer_date   = $request->retainer_date;
            $retainer->due_date        = $request->due_date;
            $retainer->customer_id     = $request->customer_id;
            $retainer->warehouse_id    = $request->filled('warehouse_id') ? $request->warehouse_id : null;
            $retainer->payment_terms   = $request->payment_terms;
            $retainer->notes           = $request->notes;
            $retainer->subtotal        = $totals['subtotal'];
            $retainer->tax_amount      = $totals['tax_amount'];
            $retainer->discount_amount = $totals['discount_amount'];
            $retainer->total_amount    = $totals['total_amount'];
            $retainer->balance_amount  = $totals['total_amount'];
            $retainer->creator_id      = Auth::id();
            $retainer->created_by      = creatorId();
            app(AuditTrail::class)->created(function () use ($retainer, $request) {
                $retainer->save();
                $this->createRetainerItems($retainer->id, $request->items);

                return $retainer;
            });

            try {
                CreateRetainer::dispatch($request, $retainer);
            } catch (\Throwable $th) {
                return back()->with('error', $th->getMessage());
            }

            return redirect()->route('retainers.index')->with('success', __('The retainer has been created successfully.'));
        } else {
            return redirect()->route('retainers.index')->with('error', __('Permission denied'));
        }
    }

    public function show(SalesRetainer $retainer)
    {
        if (Auth::user()->can('view-retainer')) {
            if (!$this->canAccessRetainer($retainer)) {
                return redirect()->route('retainers.index')->with('error', __('Permission denied'));
            }

            $retainer->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'warehouse']);

            return Inertia::render('Retainer/Retainers/View', [
                'retainer' => $this->withoutPrivateFields($retainer)
            ]);
        } else {
            return redirect()->route('retainers.index')->with('error', __('Permission denied'));
        }
    }

    public function edit(SalesRetainer $retainer)
    {
        if (Auth::user()->can('edit-retainer')) {
            if (!$this->canAccessRetainer($retainer)) {
                return redirect()->route('retainers.index')->with('error', __('Permission denied'));
            }

            if ($retainer->status != 'draft') {
                return redirect()->route('retainers.index')->with('error', __('Cannot update sent retainer.'));
            }

            $retainer->load(['items.taxes']);
            $customers  = User::where('type', 'client')->select('id', 'name', 'email')->where('created_by', creatorId())->get();
            $warehouses = Warehouse::where('is_active', true)->select('id', 'name', 'address')->where('created_by', creatorId())->get();

            return Inertia::render('Retainer/Retainers/Edit', [
                'retainer'   => $retainer,
                'customers'  => $customers,
                'warehouses' => $warehouses
            ]);
        } else {
            return redirect()->route('retainers.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateRetainerRequest $request, SalesRetainer $retainer)
    {
        if (Auth::user()->can('edit-retainer') && $this->canAccessRetainer($retainer)) {
            if ($retainer->status != 'draft') {
                return redirect()->route('retainers.index')->with('error', __('Cannot update sent retainer.'));
            }

            $totals = $this->calculateTotals($request->items);

            $retainer->retainer_date   = $request->retainer_date;
            $retainer->due_date        = $request->due_date;
            $retainer->customer_id     = $request->customer_id;
            $retainer->warehouse_id    = $request->filled('warehouse_id') ? $request->warehouse_id : null;
            $retainer->payment_terms   = $request->payment_terms;
            $retainer->notes           = $request->notes;
            $retainer->subtotal        = $totals['subtotal'];
            $retainer->tax_amount      = $totals['tax_amount'];
            $retainer->discount_amount = $totals['discount_amount'];
            $retainer->total_amount    = $totals['total_amount'];
            $retainer->balance_amount  = $totals['total_amount'] - $retainer->paid_amount;
            $updated = app(AuditTrail::class)->record($retainer, 'changed', function () use ($retainer, $request) {
                $retainer->save();
                $retainer->items()->delete();
                $this->createRetainerItems($retainer->id, $request->items);
            }, status: 'draft');
            if ($updated === false) {
                return redirect()->route('retainers.index')->with('error', __('Cannot update sent retainer.'));
            }

            UpdateRetainer::dispatch($request, $retainer);

            return redirect()->route('retainers.index')->with('success', __('The retainer details are updated successfully.'));
        } else {
            return redirect()->route('retainers.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(SalesRetainer $retainer)
    {
        if (Auth::user()->can('delete-retainer') && $this->canAccessRetainer($retainer)) {
            if ($retainer->status !== 'draft') {
                return back()->with('error', __('Only draft retainers can be deleted.'));
            }

            $deleted = app(AuditTrail::class)->record($retainer, 'deleted', function () use ($retainer) {
                DestroyRetainer::dispatch($retainer);

                return $retainer->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Only draft retainers can be deleted.'));
            }

            return back()->with('success', __('The retainer has been deleted.'));
        } else {
            return redirect()->route('retainers.index')->with('error', __('Permission denied'));
        }
    }

    private function calculateTotals($items)
    {
        $subtotal      = 0;
        $totalTax      = 0;
        $totalDiscount = 0;

        foreach ($items as $item) {
            $lineTotal      = $item['quantity'] * $item['unit_price'];
            $discountAmount = ($lineTotal * ($item['discount_percentage'] ?? 0)) / 100;
            $afterDiscount  = $lineTotal - $discountAmount;
            $taxAmount      = ($afterDiscount * ($item['tax_percentage'] ?? 0)) / 100;

            $subtotal      += $lineTotal;
            $totalDiscount += $discountAmount;
            $totalTax      += $taxAmount;
        }

        return [
            'subtotal'        => $subtotal,
            'tax_amount'      => $totalTax,
            'discount_amount' => $totalDiscount,
            'total_amount'    => $subtotal + $totalTax - $totalDiscount
        ];
    }

    private function createRetainerItems($retainerId, $items)
    {
        foreach ($items as $itemData) {
            $item                      = new SalesRetainerItem();
            $item->retainer_id         = $retainerId;
            $item->product_id          = $itemData['product_id'];
            $item->quantity            = $itemData['quantity'];
            $item->unit_price          = $itemData['unit_price'];
            $item->discount_percentage = $itemData['discount_percentage'] ?? 0;
            $item->tax_percentage      = $itemData['tax_percentage'] ?? 0;

            $lineTotal             = $item->quantity * $item->unit_price;
            $item->discount_amount = ($lineTotal * $item->discount_percentage) / 100;
            $afterDiscount         = $lineTotal - $item->discount_amount;
            $item->tax_amount      = ($afterDiscount * $item->tax_percentage) / 100;
            $item->total_amount    = $afterDiscount + $item->tax_amount;

            $item->save();

            if (isset($itemData['taxes']) && is_array($itemData['taxes'])) {
                foreach ($itemData['taxes'] as $tax) {
                    $retainerItemTax           = new SalesRetainerItemTax();
                    $retainerItemTax->item_id  = $item->id;
                    $retainerItemTax->tax_name = $tax['tax_name'];
                    $retainerItemTax->tax_rate = $tax['tax_rate'] ?? $tax['rate'] ?? 0;
                    $retainerItemTax->save();
                }
            }
        }
    }

    public function sent(SalesRetainer $retainer)
    {
        if (Auth::user()->can('sent-retainer') && $this->canAccessRetainer($retainer)) {
            if ($retainer->status !== 'draft') {
                return back()->with('error', __('Only draft retainers can be sent.'));
            }

            $done = app(AuditTrail::class)->record($retainer, 'sent', function () use ($retainer) {
                SentSalesRetainer::dispatch($retainer);

                return $retainer->update(['status' => 'sent']);
            }, status: 'draft');
            if ($done === false) {
                return back()->with('error', __('Only draft retainers can be sent.'));
            }

            return back()->with('success', __('The retainer has been sent successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function accept(SalesRetainer $retainer)
    {
        if (Auth::user()->can('accept-retainer') && $this->canAccessRetainer($retainer)) {
            if ($retainer->status !== 'sent') {
                return back()->with('error', __('Only sent retainers can be accepted.'));
            }

            $done = app(AuditTrail::class)->record($retainer, 'accepted', function () use ($retainer) {
                AcceptSalesRetainer::dispatch($retainer);

                return $retainer->update(['status' => 'accepted']);
            }, status: 'sent');
            if ($done === false) {
                return back()->with('error', __('Only sent retainers can be accepted.'));
            }

            return back()->with('success', __('The retainer has been accepted successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function reject(SalesRetainer $retainer)
    {
        if (Auth::user()->can('reject-retainer') && $this->canAccessRetainer($retainer)) {
            if ($retainer->status !== 'sent') {
                return back()->with('error', __('Only sent retainers can be rejected.'));
            }

            $done = app(AuditTrail::class)->record($retainer, 'rejected', function () use ($retainer) {
                RejectSalesRetainer::dispatch($retainer);

                return $retainer->update(['status' => 'rejected']);
            }, status: 'sent');
            if ($done === false) {
                return back()->with('error', __('Only sent retainers can be rejected.'));
            }

            return back()->with('success', __('The retainer has been rejected successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function print(SalesRetainer $retainer)
    {
        if (Auth::user()->can('print-retainer') && $this->canAccessRetainer($retainer)) {
            $retainer->load(['customer', 'customerDetails', 'items.product', 'items.taxes', 'warehouse']);

            return Inertia::render('Retainer/Retainers/Print', [
                'retainer' => $this->withoutPrivateFields($retainer)
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function duplicate(SalesRetainer $retainer)
    {
        if (Auth::user()->can('duplicate-retainer') && $this->canAccessRetainer($retainer)) {
            $retainer->load(['items.taxes']);

            $duplicate                       = $retainer->replicate();
            $duplicate->status               = 'draft';
            $duplicate->converted_to_invoice = false;
            $duplicate->invoice_id           = null;
            $duplicate->retainer_number      = null;
            $duplicate->paid_amount          = 0;
            $duplicate->balance_amount       = $duplicate->total_amount;
            $duplicate->creator_id           = Auth::id();
            app(AuditTrail::class)->created(function () use ($duplicate, $retainer) {
                $duplicate->save();

                foreach ($retainer->items as $item) {
                    $newItem              = $item->replicate();
                    $newItem->retainer_id = $duplicate->id;
                    $newItem->save();

                    foreach ($item->taxes as $tax) {
                        $newTax          = $tax->replicate();
                        $newTax->item_id = $newItem->id;
                        $newTax->save();
                    }
                }

                return $duplicate;
            });

            return back()->with('success', __('Retainer duplicated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function convertToInvoice(SalesRetainer $retainer)
    {
        if (Auth::user()->can('convert-to-invoice-retainer') && $this->canAccessRetainer($retainer)) {
            try {
                // Locked and saved together: a double click cannot make two invoices, and a failed journal leaves nothing behind.
                $error = app(AuditTrail::class)->record($retainer, 'converted_to_invoice', function () use ($retainer) {
                    $locked = SalesRetainer::whereKey($retainer->id)->lockForUpdate()->firstOrFail();
                    if ($locked->converted_to_invoice) {
                        return __('Retainer already converted to invoice.');
                    }
                    if ($locked->paid_amount <= 0) {
                        return __('Retainer must have at least one payment to be converted.');
                    }

                    $this->makeInvoice($locked);

                    return null;
                });
            } catch (\Throwable $th) {
                report($th);

                return back()->with('error', $th instanceof \Illuminate\Database\QueryException ? __('The retainer could not be converted.') : $th->getMessage());
            }

            if ($error) {
                return back()->with('error', $error);
            }

            return back()->with('success', __('Retainer converted to invoice successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function makeInvoice(SalesRetainer $retainer): void
    {
        $retainer->load(['items.taxes', 'items.product:id,type']);

        // Create sales invoice from retainer
        $invoice                  = new SalesInvoice();
        // Set here, not left to the database default: the journal and stock listeners read it.
        $invoice->type            = $retainer->items->every(fn ($item) => $item->product?->type === 'service') ? 'service' : 'product';
        $invoice->customer_id     = $retainer->customer_id;
        $invoice->warehouse_id    = $retainer->warehouse_id;
        $invoice->invoice_date    = now();
        $invoice->due_date        = $retainer->due_date->max(today());
        $invoice->subtotal        = $retainer->subtotal;
        $invoice->tax_amount      = $retainer->tax_amount;
        $invoice->discount_amount = $retainer->discount_amount;
        $invoice->total_amount    = $retainer->total_amount;
        $invoice->paid_amount     = $retainer->paid_amount;
        $invoice->balance_amount  = $retainer->total_amount - $retainer->paid_amount;
        $invoice->status          = $retainer->status;
        $invoice->payment_terms   = $retainer->payment_terms;
        $invoice->notes           = $retainer->notes;
        $invoice->creator_id      = Auth::id();
        $invoice->created_by      = creatorId();
        app(AuditTrail::class)->created(function () use ($invoice, $retainer) {
            $invoice->save();

            // Copy retainer items to invoice items
            foreach ($retainer->items as $retainerItem) {
                $invoiceItem                      = new SalesInvoiceItem();
                $invoiceItem->invoice_id          = $invoice->id;
                $invoiceItem->product_id          = $retainerItem->product_id;
                $invoiceItem->quantity            = $retainerItem->quantity;
                $invoiceItem->unit_price          = $retainerItem->unit_price;
                $invoiceItem->discount_percentage = $retainerItem->discount_percentage;
                $invoiceItem->discount_amount     = $retainerItem->discount_amount;
                $invoiceItem->tax_percentage      = $retainerItem->tax_percentage;
                $invoiceItem->tax_amount          = $retainerItem->tax_amount;
                $invoiceItem->total_amount        = $retainerItem->total_amount;
                $invoiceItem->save();

                // Copy tax details
                foreach ($retainerItem->taxes as $tax) {
                    $invoiceTax           = new SalesInvoiceItemTax();
                    $invoiceTax->item_id  = $invoiceItem->id;
                    $invoiceTax->tax_name = $tax->tax_name;
                    $invoiceTax->tax_rate = $tax->tax_rate;
                    $invoiceTax->save();
                }
            }

            return $invoice;
        });

        ConvertSalesRetainer::dispatch($retainer, $invoice);

        // Mark retainer as converted
        $retainer->converted_to_invoice = true;
        $retainer->invoice_id           = $invoice->id;
        $retainer->status               = 'converted';
        $retainer->save();
    }

    /** Clients open these pages too: send only what the page shows. */
    private function withoutPrivateFields(SalesRetainer $retainer): SalesRetainer
    {
        $retainer->customer?->setVisible(['id', 'name', 'email']);
        $retainer->customerDetails?->makeHidden(['notes']);
        $retainer->warehouse?->setVisible(['id', 'name']);
        $retainer->items->each(fn ($item) => $item->product?->setVisible(['id', 'name', 'sku', 'description']));

        return $retainer;
    }

    private function canAccessRetainer(SalesRetainer $retainer)
    {
        if ($retainer->created_by != creatorId() || (Auth::user()->type === 'client' && $retainer->status === 'draft')) {
            return false;
        }

        if (Auth::user()->can('manage-any-retainer')) {
            return $retainer->created_by == creatorId();
        } elseif (Auth::user()->can('manage-own-retainer')) {
            return $retainer->creator_id == Auth::id() || $retainer->customer_id == Auth::id();
        } else {
            return false;
        }
    }

    public function getWarehouseProducts(Request $request)
    {
        if (Auth::user()->can('create-retainer') || Auth::user()->can('edit-retainer')) {
            $validated = $request->validate([
                'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('created_by', creatorId())],
            ]);
            $warehouseId = $validated['warehouse_id'] ?? null;

            $productsQuery = ProductServiceItem::select('id', 'name', 'sku', 'sale_price', 'tax_ids', 'unit', 'type')
                ->where('is_active', true)
                ->where('created_by', creatorId());

            if ($warehouseId) {
                $productsQuery
                    ->whereHas('warehouseStocks', function ($q) use ($warehouseId) {
                    $q->where('warehouse_id', $warehouseId)
                        ->where('quantity', '>', 0);
                })
                    ->with(['warehouseStocks' => function ($q) use ($warehouseId) {
                        $q->where('warehouse_id', $warehouseId);
                    }]);
            }

            $products = $productsQuery
                ->get()
                ->map(function ($product) use ($warehouseId) {
                    $productData = [
                        'id'             => $product->id,
                        'name'           => $product->name,
                        'sku'            => $product->sku,
                        'sale_price'     => $product->sale_price,
                        'unit'           => $product->unit,
                        'type'           => $product->type,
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
                    }

                    return $productData;
                });
            return response()->json($products);
        } else {
            return response()->json([], 403);
        }
    }
}
