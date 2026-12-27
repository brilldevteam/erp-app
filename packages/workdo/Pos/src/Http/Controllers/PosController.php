<?php

namespace Workdo\Pos\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\User;
use App\Models\Warehouse;
use Workdo\ProductService\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Pos\Events\CreatePos;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosItem;
use Workdo\Pos\Http\Requests\StorePosRequest; 
use Workdo\Pos\Models\PosPayment;
use Workdo\Pos\Models\PosDiscount;
use Workdo\ProductService\Models\ProductServiceTax;
use App\Models\EmailTemplate;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\Pos\Traits\getDiscountFromTrait;

class PosController extends Controller
{
    use getDiscountFromTrait;
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-pos-orders')){
            $query = Pos::with(['customer:id,name', 'customerDetails', 'warehouse:id,name', 'payment:pos_id,discount,amount,discount_amount'])
                ->withCount('items')
                ->where('created_by', creatorId());

            if ($request->filled('search')) {
                $search = $request->get('search');
                $query->where(function($q) use ($search) {
                    $q->where('sale_number', 'like', "%{$search}%")
                      ->orWhereHas('customer', function($customerQuery) use ($search) {
                          $customerQuery->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('warehouse', function($warehouseQuery) use ($search) {
                          $warehouseQuery->where('name', 'like', "%{$search}%");
                      });
                });
            }

            if ($request->filled('customer')) {
                $customer = $request->get('customer');
                $query->whereHas('customer', function($customerQuery) use ($customer) {
                    $customerQuery->where('name', 'like', "%{$customer}%");
                });
            }

            if ($request->filled('warehouse')) {
                $warehouse = $request->get('warehouse');
                $query->whereHas('warehouse', function($warehouseQuery) use ($warehouse) {
                    $warehouseQuery->where('name', 'like', "%{$warehouse}%");
                });
            }

            $sortField = $request->get('sort', 'created_at');
            $sortDirection = $request->get('direction', 'desc');

            if (in_array($sortField, ['sale_number', 'total', 'created_at'])) {
                $query->orderBy($sortField, $sortDirection);
            } else {
                $query->latest();
            }

            $perPage = $request->get('per_page', 10);
            $sales = $query->paginate($perPage)->withQueryString();

            $sales->getCollection()->transform(function($sale) {
                $totals = PosItem::where('pos_id', $sale->id)
                    ->selectRaw('SUM(total_amount) as total_amount, SUM(tax_amount) as tax_amount')
                    ->first();
                $sale->total = ($totals->total_amount > 0) ? $totals->total_amount : ($sale->payment ? $sale->payment->discount_amount : 0);
                $sale->tax_amount = $totals->tax_amount ?? 0;
                return $sale;
            });

            return Inertia::render('Pos/PosOrder/Index', [
                'sales' => $sales,
            ]);
        }else{
            return redirect()->route('warehouses.index')->with('error', __('Permission denied'));

        }
    }

    public function create(Request $request)
    {
        if(Auth::user()->can('create-pos')){
            $customers = User::whereHas('roles', function($query) {
                $query->where('name', 'client');
            })->where('created_by', creatorId())->select('id', 'name', 'email')->get();

            $warehouses = Warehouse::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'name', 'address')
                ->get();

            // Only categories that hold something the till can sell.
            $categories = ProductServiceCategory::where('created_by', creatorId())
                ->whereIn('id', ProductServiceItem::where('created_by', creatorId())
                    ->where('is_active', true)
                    ->where('type', '!=', 'service')
                    ->where('sale_price', '>', 0)
                    ->select('category_id'))
                ->select('id', 'name', 'color')
                ->get();

            $counters = PosBillingCounter::where('created_by', creatorId())
                ->where('status', true)
                ->select('id', 'name', 'code', 'bank_account_id')
                ->get();

            $discounts = PosDiscount::active()
                ->forWorkspace()
                ->with('products:id')
                ->select('id', 'name', 'discount_type', 'discount_value', 'min_quantity', 'start_date', 'end_date', 'category_id')
                ->get()
                ->map(fn($d) => [
                    'id'             => $d->id,
                    'name'           => $d->name,
                    'discount_type'  => $d->discount_type,
                    'discount_value' => (float) $d->discount_value,
                    'min_quantity'   => $d->min_quantity,
                    'start_date'     => $d->start_date->toDateString(),
                    'end_date'       => $d->end_date->toDateString(),
                    'category_id'    => $d->category_id,
                    'product_ids'    => $d->products->pluck('id')->toArray(),
                ]);

            // Billing a dine-in order: its lines fill the cart (only an open order of this company).
            $kitchenOrder = null;
            if ($request->filled('kitchen_order')) {
                $order = \Workdo\Pos\Models\PosKitchenOrder::where('created_by', creatorId())->where('status', 'open')
                    ->with(['table:id,name', 'items' => fn ($q) => $q->where('status', '!=', 'cancelled')])->find($request->input('kitchen_order'));
                if ($order) {
                    $kitchenOrder = [
                        'id' => $order->id, 'number' => $order->order_number, 'table' => $order->table?->name,
                        'key' => \Workdo\Pos\Models\PosKitchenOrder::linesKey($order->items),
                        'items' => $order->items->groupBy('product_id')->map(fn ($g, $id) => ['id' => (int) $id, 'quantity' => (int) $g->sum('quantity')])->values(),
                    ];
                }
            }

            return Inertia::render('Pos/Pos/Create', [
                'kitchenOrder' => $kitchenOrder,
                'customers' => $customers,
                'warehouses' => $warehouses,
                'categories' => $categories,
                'counters'   => $counters,
                'discounts'  => $discounts,
            ]);
        }else{
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    public function getProducts(Request $request)
    {
        $warehouseId = $request->get('warehouse_id');
        $categoryId = $request->get('category_id');

        if (!$warehouseId) {
            return response()->json([]);
        }

        $query = ProductServiceItem::select('id', 'name', 'sku', 'sale_price', 'category_id', 'image', 'tax_ids')
            ->with(['category:id,name', 'warehouseStocks' => function($q) use ($warehouseId) {
                $q->where('warehouse_id', $warehouseId)->where('quantity', '>', 0);
            }])
            ->where(function($q) use ($warehouseId) {
                // Sold from its own stock, or made from raw materials by its recipe.
                $q->whereHas('warehouseStocks', function($s) use ($warehouseId) {
                    $s->where('warehouse_id', $warehouseId)->where('quantity', '>', 0);
                })->orWhereHas('recipe', fn($r) => $r->where('is_active', true)->has('items'));
            })
            ->where('created_by', creatorId())
            ->where('is_active', true)
            ->where('type', '!=', 'service')
            // Items without a selling price (raw materials, supplies) are not sold at the till.
            ->where('sale_price', '>', 0);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $recipes = app(\Workdo\ProductService\Services\RecipeStockService::class);

        $products = $query->get()
            ->map(function($product) use ($recipes, $warehouseId) {
                $warehouseStock = $product->warehouseStocks->first();
                $recipe = $recipes->recipeFor($product->id);
                $available = $recipe
                    ? $recipes->availablePortions($recipe, (int) $warehouseId)
                    : ($warehouseStock ? $warehouseStock->quantity : 0);
                $taxes = [];
                if ($product->tax_ids && is_array($product->tax_ids) && !empty($product->tax_ids)) {
                    $taxes = \Workdo\ProductService\Models\ProductServiceTax::whereIn('id', $product->tax_ids)
                        ->where('created_by', creatorId())
                        ->get(['id', 'tax_name', 'rate'])
                        ->map(function($tax) {
                            return [
                                'id' => $tax->id,
                                'name' => $tax->tax_name,
                                'rate' => $tax->rate
                            ];
                        })
                        ->toArray();
                }

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'price' => $product->sale_price,
                    'stock' => $available,
                    'category' => $product->category ? $product->category->name : null,
                    'category_id' => $product->category_id,
                    'image' => $product->image,
                    'tax_ids_debug' => $product->tax_ids,
                    'taxes' => $taxes
                ];
            })
            ->filter(fn($product) => $product['stock'] > 0)
            ->values();

        return response()->json($products);
    }

    public function store(StorePosRequest $request)
    {
        if(Auth::user()->can('create-pos')){
            $validated = $request->validated();

            $sale = null;
            $posPayment = null;
            try {
                // The sale, its stock movement, the cash register entry and the accounting are saved together.
                // If any step fails, nothing is saved and the cashier sees why (it used to say "created" anyway).
                app(AuditTrail::class)->created(function () use ($request, $validated, &$sale, &$posPayment) {
                    $saleNumber = Pos::generateSaleNumber();
                    $sale = new Pos();
                    $sale->sale_number = $saleNumber;
                    $sale->customer_id = $validated['customer_id'] ?? null;
                    $sale->warehouse_id = $validated['warehouse_id'];
                    // The request already checked the counter belongs to this company and took its bank account.
                    $sale->billing_counter_id = $validated['billing_counter_id'];
                    $sale->bank_account_id = $validated['bank_account_id'] ?? null;
                    $sale->pos_date = $validated['pos_date'] ?? now()->toDateString();
                    $sale->creator_id = Auth::id();
                    $sale->created_by = creatorId();
                    $sale->save();

                    // Billing a dine-in order closes it (checked again here, inside the transaction, so it is billed once).
                    if (!empty($validated['kitchen_order_id'])) {
                        $kot = \Workdo\Pos\Models\PosKitchenOrder::where('created_by', creatorId())->where('status', 'open')
                            ->lockForUpdate()->find($validated['kitchen_order_id']);
                        if (!$kot) {
                            throw new \RuntimeException(__('This dine-in order is already billed or closed.'));
                        }
                        // A dish added after the cashier opened the bill is not in this sale: stop, so it is not served for free.
                        if (! hash_equals(\Workdo\Pos\Models\PosKitchenOrder::linesKey($kot->items()->lockForUpdate()->get()), (string) ($validated['kitchen_order_key'] ?? ''))) {
                            throw new \RuntimeException(__('The order changed after this bill was opened. Check the updated cart and charge again.'));
                        }
                        $kot->items()->whereIn('status', ['draft', 'sent', 'preparing', 'ready'])->update(['status' => 'served']);
                        $kot->update(['status' => 'paid', 'pos_id' => $sale->id]);
                    }

                    $finalAmount = 0;
                    $totalDiscount = 0;
                    foreach ($validated['items'] as $item) {
                        $product = ProductServiceItem::where('created_by', creatorId())->findOrFail($item['id']);
                        $price = (float) $product->sale_price;

                        $subtotal = $item['quantity'] * $price;

                        // Discount from the active POS discount rules, worked out here (the browser value is not trusted).
                        $discountRule = $this->getApplicableDiscount($product->id, $item['quantity'], $product->category_id, $price);
                        $ruleDiscount = $discountRule
                            ? $this->calculateDiscountAmount($price, $discountRule) * $item['quantity']
                            : 0;
                        // A manual discount on top of the rules, only for staff with the permission (checked in the request).
                        $manualDiscount = round((float) ($item['manual_discount'] ?? 0), 2);
                        $itemDiscountAmount = min($ruleDiscount + $manualDiscount, $subtotal);
                        $itemDiscountValue = $discountRule ? (float) $discountRule->discount_value : 0;
                        $discountedSubtotal = $subtotal - $itemDiscountAmount;

                        $taxAmount = 0;
                        $taxIds = null;
                        if ($product && $product->tax_ids && is_array($product->tax_ids) && !empty($product->tax_ids)) {
                            $taxIds = $product->tax_ids;
                            $taxes = ProductServiceTax::whereIn('id', $taxIds)
                                ->where('created_by', creatorId())
                                ->get();

                            foreach ($taxes as $tax) {
                                $taxAmount += $discountedSubtotal * ($tax->rate / 100);
                            }
                        }
                        $totalDiscount += $itemDiscountAmount;
                        $totalAmount = $discountedSubtotal + $taxAmount;
                        $finalAmount+= $totalAmount;
                        $saleItem = new PosItem();
                        $saleItem->pos_id = $sale->id;
                        $saleItem->product_id = $item['id'];
                        $saleItem->quantity = $item['quantity'];
                        $saleItem->price = $price;
                        $saleItem->tax_ids = $taxIds;
                        $saleItem->subtotal = $subtotal;
                        $saleItem->tax_amount = $taxAmount;
                        $saleItem->total_amount = $totalAmount;
                        $saleItem->item_discount_value = $itemDiscountValue;
                        $saleItem->item_discount_amount = $itemDiscountAmount;
                        $saleItem->creator_id = Auth::id();
                        $saleItem->created_by = creatorId();
                        $saleItem->save();

                    }

                    $posPayment = new PosPayment();
                    $posPayment->pos_id = $sale->id;
                    $posPayment->discount = $totalDiscount;
                    $posPayment->amount = $finalAmount;
                    $posPayment->discount_amount = $finalAmount;
                    $posPayment->creator_id = Auth::id();
                    $posPayment->created_by = creatorId();

                    $posPayment->save();

                    CreatePos::dispatch($request, $sale);

                    return $sale;
                });
            } catch (\Throwable $th) {
                report($th);
                $message = $th instanceof \Illuminate\Database\QueryException
                    ? __('The sale could not be saved. Please try again.')
                    : __('The sale could not be saved: :reason', ['reason' => $th->getMessage()]);

                return back()->withErrors(['pos' => $message]);
            }

            // The sale is saved; a problem with the notification email must not undo it.
            try {
                $sale->load('items.product');
                
                if(company_setting('Create POS') == 'on') {
                    $itemDetails = $sale->items->map(function($item) {
                        return ($item->product->name ?? '-') . ' x ' . $item->quantity;
                    })->implode(', ');
                    $emailData = [
                        'sales_customer_name' => $sale->customer->name ?? null,
                        'warehouse_name' => $sale->warehouse->name ?? null,
                        'total_amount' => $posPayment->amount ?? null,
                        'discount_amount' => $posPayment->discount ?? null,
                        'item_details' => $itemDetails,
                    ];
                    $message = EmailTemplate::sendEmailTemplate('Create POS', [$sale->customer->email ?? null], $emailData);
                    if($message['is_success'] == false && !empty($message['error'])) {
                        return back()
                            ->with('success', __('The POS sale has been created successfully.'))
                            ->with('error', $message['error']);
                    }
                }
            } catch (\Throwable $th) {
                report($th);
            }

            return back()->with('success', __('The POS sale has been created successfully.'));
        }else{
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Pos $sale)
    {
        if(Auth::user()->can('view-pos-orders') &&  $sale->created_by == creatorId() && ($sale->customer_id == Auth::id() || $sale->creator_id == Auth::id())){
            $sale->load([
                'customer:id,name',
                'customerDetails',
                'warehouse:id,name',
                'items:id,pos_id,product_id,quantity,price,subtotal,item_discount_amount,tax_ids,tax_amount,total_amount',
                'items.product:id,name,sku',
                'payment:pos_id,discount,amount,discount_amount'
            ]);
            $totals = PosItem::where('pos_id', $sale->id)
                ->selectRaw('SUM(subtotal) as subtotal, SUM(item_discount_amount) as total_discount, SUM(tax_amount) as tax_amount, SUM(total_amount) as total_amount')
                ->first();

            $sale->subtotal = $totals->subtotal ?? 0;
            $sale->discount_amount = $totals->total_discount ?? 0;
            $sale->tax_amount = $totals->tax_amount ?? 0;
            $sale->total_amount = $totals->total_amount ?? 0;

            $sale->items->each(function($item) {
                $taxes = [];
                if ($item->tax_ids && is_array($item->tax_ids)) {
                    $taxes = ProductServiceTax::whereIn('id', $item->tax_ids)
                        ->where('created_by', creatorId())
                        ->get(['id', 'tax_name', 'rate'])
                        ->toArray();
                }
                $item->taxes = $taxes;
            });

            return Inertia::render('Pos/PosOrder/Show', [
                'sale' => $sale,
            ]);
        }else{
           return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    /** Cancels a completed sale: stock, money and accounting all go back. */
    public function void(Request $request, Pos $sale, \Workdo\Pos\Services\PosVoidService $voider)
    {
        if (!Auth::user()->can('void-pos-orders')) {
            return redirect()->route('pos.orders')->with('error', __('Permission denied'));
        }

        $validated = $request->validate(['reason' => 'required|string|min:3|max:255']);

        try {
            $voider->void($sale, $validated['reason']);
        } catch (\Throwable $th) {
            report($th);
            return back()->with('error', __('The sale could not be voided: :reason', ['reason' => $th->getMessage()]));
        }

        return back()->with('success', __('The sale has been voided and its stock and accounting entries reversed.'));
    }

    public function barcode()
    {
        if(Auth::user()->can('manage-pos-barcodes')){
            $warehouses = Warehouse::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'name')
                ->get();

            return Inertia::render('Pos/Barcode/Index', [
                'warehouses' => $warehouses,
            ]);
        }else{
           return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    public function printBarcode(Request $request, $sale = null)
    {
        if(Auth::user()->can('manage-pos-barcodes')){
            return Inertia::render('Pos/Barcode/Print', [
                'products' => json_decode($request->get('products'), true),
                'copies' => json_decode($request->get('copies'), true),
            ]);
        }else{
           return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    public function print(Pos $sale)
    {
        // Only sales of this company can be printed.
        if(Auth::user()->can('view-pos-orders') && (int) $sale->created_by === (int) creatorId()){
            $sale->load([
                'customer:id,name',
                'customerDetails',
                'warehouse:id,name',
                'items:id,pos_id,product_id,quantity,price,subtotal,item_discount_amount,tax_ids,tax_amount,total_amount',
                'items.product:id,name,sku',
                'payment:pos_id,discount,amount,discount_amount'
            ]);

            $totals = PosItem::where('pos_id', $sale->id)
                ->selectRaw('SUM(subtotal) as subtotal, SUM(item_discount_amount) as total_discount, SUM(tax_amount) as tax_amount, SUM(total_amount) as total_amount')
                ->first();

            $sale->subtotal = $totals->subtotal ?? 0;
            $sale->discount_amount = $totals->total_discount ?? 0;
            $sale->tax_amount = $totals->tax_amount ?? 0;
            $sale->total_amount = $totals->total_amount ?? 0;

            $sale->items->each(function($item) {
                $taxes = [];
                if ($item->tax_ids && is_array($item->tax_ids)) {
                    $taxes = ProductServiceTax::whereIn('id', $item->tax_ids)
                        ->where('created_by', creatorId())
                        ->get(['id', 'tax_name', 'rate'])
                        ->toArray();
                }
                $item->taxes = $taxes;
            });

            return Inertia::render('Pos/PosOrder/Print', [
                'sale' => $sale,
            ]);
        }else{
           return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }
    public function getNextPosNumber()
    {
        return response()->json([
            'pos_number' => Pos::generateSaleNumber()
        ]);
    }
}
