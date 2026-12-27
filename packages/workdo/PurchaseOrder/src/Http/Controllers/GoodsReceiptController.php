<?php

namespace Workdo\PurchaseOrder\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\GoodsReceiptService;

/** Goods receipts and their returns (Shakir Part C, stage 1: quantities only, no stock or journal). */
class GoodsReceiptController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('manage-goods-receipts'), 403);
        $query = GoodsReceipt::with(['purchaseOrder:id,purchase_order_number', 'vendor:id,name', 'warehouse:id,name'])
            ->withCount('items')->where('created_by', creatorId());
        if (!Auth::user()->can('manage-any-goods-receipts')) {
            $query->where('creator_id', Auth::id());
        }
        $query->when($request->search, function ($q, $value) {
            $search = trim($value);
            $q->where(fn ($w) => $w->where('receipt_number', 'like', "%{$search}%")->orWhere('vendor_reference', 'like', "%{$search}%")
                ->orWhereHas('purchaseOrder', fn ($po) => $po->where('purchase_order_number', 'like', "%{$search}%")));
        })->when($request->status, fn ($q, $v) => $q->where('status', $v))->when($request->type, fn ($q, $v) => $q->where('type', $v));

        return Inertia::render('PurchaseOrder/GoodsReceipts/Index', [
            'receipts' => $query->orderByDesc('receipt_date')->orderByDesc('id')->paginate($request->integer('per_page', 15))->withQueryString(),
            'filters' => $request->only(['search', 'status', 'type']),
            'enabled' => GoodsReceiptPolicy::enabled(),
            'posting' => GrniPosting::enabled(),
            'canSettings' => Auth::user()->type === 'company' || Auth::user()->can('manage-chart-of-accounts'),
            'canAccrual' => Auth::user()->can('post-grni-accrual'),
        ]);
    }

    public function create(PurchaseOrder $purchaseOrder, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeOrder($purchaseOrder, 'create-goods-receipts');
        $purchaseOrder->load(['vendor:id,name', 'warehouse:id,name', 'items']);
        $received = $service->netReceived($purchaseOrder->items->pluck('id')->all());
        $lines = $purchaseOrder->items->map(fn ($item) => [
            'id' => $item->id, 'item_name' => $item->item_name, 'unit' => $item->unit,
            'ordered' => (float) $item->quantity, 'received' => $received[$item->id] ?? 0.0,
            'open' => max(0, round((float) $item->quantity - ($received[$item->id] ?? 0), 4)),
        ])->values();

        return Inertia::render('PurchaseOrder/GoodsReceipts/Create', [
            'posting' => GrniPosting::enabled(),
            'mode' => 'receipt',
            'order' => $purchaseOrder->only(['id', 'purchase_order_number', 'order_status', 'warehouse_id']) + ['vendor' => $purchaseOrder->vendor?->name],
            'lines' => $lines,
            'warehouses' => $this->warehouses(),
            'canReceive' => Auth::user()->can('receive-goods-receipts'),
        ]);
    }

    public function store(Request $request, PurchaseOrder $purchaseOrder, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeOrder($purchaseOrder, 'create-goods-receipts');
        $data = $this->validated($request, true);
        if (!empty($data['receive'])) {
            abort_unless(Auth::user()->can('receive-goods-receipts'), 403);
        }
        $receipt = $service->create($purchaseOrder, $data, Auth::id());

        return redirect()->route('goods-receipts.show', $receipt)->with('success', $receipt->status === 'received'
            ? __('Goods received.') : __('Goods receipt saved as a draft.'));
    }

    public function show(GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'manage-goods-receipts');
        $goodsReceipt->load(['purchaseOrder:id,purchase_order_number,order_status,receipt_status,billing_status', 'vendor:id,name', 'warehouse:id,name',
            'items', 'creator:id,name', 'receiver:id,name', 'returnOf:id,receipt_number', 'returns:id,return_of_id,receipt_number,status,receipt_date']);
        $returnable = $goodsReceipt->type === 'receipt' && $goodsReceipt->status === 'received'
            ? $goodsReceipt->items->sum(fn ($line) => $service->returnable($line->id, $line->purchase_order_item_id, (float) $line->quantity)) > 0
            : false;

        return Inertia::render('PurchaseOrder/GoodsReceipts/Show', ['receipt' => $goodsReceipt, 'returnable' => $returnable,
            'journal' => app(GrniPosting::class)->previewReceipt($goodsReceipt)]);
    }

    public function receive(GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'receive-goods-receipts');
        $service->receive($goodsReceipt, Auth::id());

        return back()->with('success', __('Goods received.'));
    }

    public function cancel(Request $request, GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'cancel-goods-receipts');
        $data = $request->validate(['reason' => 'required|string|max:1000']);
        $service->cancel($goodsReceipt, Auth::id(), $data['reason']);

        return back()->with('success', __('Goods receipt cancelled.'));
    }

    public function destroy(GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'delete-goods-receipts');
        $order = $goodsReceipt->purchase_order_id;
        $service->delete($goodsReceipt);

        return redirect()->route('purchase-orders.show', $order)->with('success', __('Draft goods receipt deleted.'));
    }

    public function createReturn(GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'return-goods-receipts');
        abort_unless($goodsReceipt->type === 'receipt' && $goodsReceipt->status === 'received', 422, __('Only a received goods receipt can be returned.'));
        $goodsReceipt->load(['items', 'purchaseOrder:id,purchase_order_number', 'vendor:id,name']);
        $lines = $goodsReceipt->items->map(fn ($line) => [
            'id' => $line->id, 'item_name' => $line->item_name, 'unit' => $line->unit, 'ordered' => null,
            'received' => (float) $line->quantity,
            'open' => $service->returnable($line->id, $line->purchase_order_item_id, (float) $line->quantity),
        ])->values();

        return Inertia::render('PurchaseOrder/GoodsReceipts/Create', [
            'posting' => GrniPosting::enabled(),
            'mode' => 'return',
            'order' => ['id' => $goodsReceipt->purchase_order_id, 'purchase_order_number' => $goodsReceipt->purchaseOrder?->purchase_order_number,
                'vendor' => $goodsReceipt->vendor?->name, 'warehouse_id' => $goodsReceipt->warehouse_id],
            'receipt' => $goodsReceipt->only(['id', 'receipt_number', 'receipt_date']),
            'lines' => $lines,
            'warehouses' => [],
            'canReceive' => Auth::user()->can('receive-goods-receipts'),
        ]);
    }

    public function storeReturn(Request $request, GoodsReceipt $goodsReceipt, GoodsReceiptService $service)
    {
        $this->ensureEnabled();
        $this->authorizeReceipt($goodsReceipt, 'return-goods-receipts');
        $data = $this->validated($request, false);
        if (!empty($data['receive'])) {
            abort_unless(Auth::user()->can('receive-goods-receipts'), 403);
        }
        $return = $service->createReturn($goodsReceipt, $data, Auth::id());

        return redirect()->route('goods-receipts.show', $return)->with('success', $return->status === 'received'
            ? __('Goods returned.') : __('Goods return saved as a draft.'));
    }

    /** Goods receipts stay off until the company switches them on (Part C is provisional). */
    private function ensureEnabled(): void
    {
        abort_unless(GoodsReceiptPolicy::enabled(), 403, __('Goods receipts are not switched on for this company.'));
    }

    private function validated(Request $request, bool $withWarehouse): array
    {
        return $request->validate([
            'receipt_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'warehouse_id' => $withWarehouse
                ? ['nullable', Rule::exists('warehouses', 'id')->where('created_by', creatorId())]
                : ['prohibited'],
            'vendor_reference' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
            'request_token' => 'nullable|string|max:64',
            'receive' => 'nullable|boolean',
            'quantities' => 'required|array',
            'quantities.*' => 'nullable|numeric|min:0',
        ]);
    }

    /** The order of this company the user may see: their own, or any with the "any" right of orders or of receipts. */
    private function authorizeOrder(PurchaseOrder $order, string $permission): void
    {
        abort_unless(Auth::user()->can($permission) && (int) $order->created_by === (int) creatorId(), 403);
        if (!Auth::user()->can('manage-any-purchase-orders') && !Auth::user()->can('manage-any-goods-receipts')) {
            abort_unless((int) $order->creator_id === (int) Auth::id(), 403);
        }
    }

    private function authorizeReceipt(GoodsReceipt $receipt, string $permission): void
    {
        abort_unless(Auth::user()->can($permission) && (int) $receipt->created_by === (int) creatorId(), 403);
        if (!Auth::user()->can('manage-any-goods-receipts')) {
            abort_unless((int) $receipt->creator_id === (int) Auth::id(), 403);
        }
    }

    private function warehouses()
    {
        return Warehouse::where('created_by', creatorId())->where('is_active', true)->select('id', 'name')->orderBy('name')->get();
    }
}
