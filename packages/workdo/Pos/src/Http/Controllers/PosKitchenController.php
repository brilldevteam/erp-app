<?php

namespace Workdo\Pos\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Pos\Models\PosKitchenOrder;
use Workdo\Pos\Models\PosKitchenOrderItem;
use Workdo\Pos\Models\PosTable;
use Workdo\ProductService\Models\ProductServiceItem;

/**
 * Dine-in orders: floor (tables), the order of a table, the kitchen screen. Everything is scoped to the signed-in company
 * (`created_by = creatorId()`), every id from the browser is looked up inside that scope. Billing is the normal POS sale
 * (`pos.create?kitchen_order=ID`, closed by PosController::store).
 */
class PosKitchenController extends Controller
{
    private function guard(string $permission = 'manage-pos-kitchen'): void
    {
        abort_unless(Auth::user()->can($permission), 403);
    }

    private function own(PosKitchenOrder $order): PosKitchenOrder
    {
        abort_unless($order->created_by == creatorId(), 404);

        return $order;
    }

    private function openOrder(PosKitchenOrder $order): PosKitchenOrder
    {
        $this->own($order);
        abort_unless($order->status === PosKitchenOrder::OPEN, 422, __('This order is already closed.'));

        return $order;
    }

    /** Changes the lines while the order row is locked, so a sale being saved at the same moment cannot miss the change. */
    private function changeLines(PosKitchenOrder $order, \Closure $change): void
    {
        DB::transaction(function () use ($order, $change) {
            $this->openOrder(PosKitchenOrder::whereKey($order->id)->lockForUpdate()->firstOrFail());
            $change();
        });
    }

    private function price(): \Closure
    {
        return fn ($i) => (float) ($i->product->sale_price ?? 0) * $i->quantity;
    }

    public function floor()
    {
        $this->guard();
        $tables = PosTable::where('created_by', creatorId())->where('is_active', true)->orderBy('name')->get(['id', 'name', 'seats']);
        $open = PosKitchenOrder::where('created_by', creatorId())->where('status', PosKitchenOrder::OPEN)
            ->with(['items' => fn ($q) => $q->where('status', '!=', 'cancelled')->with('product:id,sale_price')])->get();
        $price = $this->price();
        $summary = fn ($o) => ['id' => $o->id, 'number' => $o->order_number, 'lines' => $o->items->count(), 'total' => round($o->items->sum($price), 2),
            'ready' => $o->items->where('status', 'ready')->count()];

        return Inertia::render('Pos/Restaurant/Floor', [
            'tables' => $tables->map(fn ($t) => $t->toArray() + ['order' => ($o = $open->firstWhere('pos_table_id', $t->id)) ? $summary($o) : null]),
            'takeaway' => $open->whereNull('pos_table_id')->map($summary)->values(),
        ]);
    }

    /** Opens the order of a table (or the existing open one), or a table-less takeaway order. */
    public function open(Request $request)
    {
        $this->guard();
        $data = $request->validate(['pos_table_id' => ['nullable', 'integer']]);
        $tableId = $data['pos_table_id'] ?? null;
        if ($tableId) {
            abort_unless(PosTable::where('created_by', creatorId())->where('is_active', true)->whereKey($tableId)->exists(), 404);
            $existing = PosKitchenOrder::where('created_by', creatorId())->where('pos_table_id', $tableId)->where('status', PosKitchenOrder::OPEN)->first();
            if ($existing) {
                return redirect()->route('pos.kitchen.order', $existing->id);
            }
        }
        $order = DB::transaction(fn () => PosKitchenOrder::create([
            'order_number' => PosKitchenOrder::nextNumber(creatorId()),
            'pos_table_id' => $tableId,
            'status' => PosKitchenOrder::OPEN,
            'creator_id' => Auth::id(),
            'created_by' => creatorId(),
        ]));

        return redirect()->route('pos.kitchen.order', $order->id);
    }

    public function show(PosKitchenOrder $kitchenOrder)
    {
        $this->guard();
        $order = $this->own($kitchenOrder)->load(['table:id,name', 'items.product:id,name,sale_price']);

        return Inertia::render('Pos/Restaurant/Order', [
            'order' => [
                'id' => $order->id, 'number' => $order->order_number, 'status' => $order->status, 'table' => $order->table?->name,
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->id, 'name' => $i->product->name ?? '-', 'price' => (float) ($i->product->sale_price ?? 0),
                    'quantity' => $i->quantity, 'notes' => $i->notes, 'status' => $i->status,
                ])->values(),
            ],
            'menu' => ProductServiceItem::where('created_by', creatorId())->where('is_active', true)->where('type', '!=', 'service')
                ->where('sale_price', '>', 0)->orderBy('name')->get(['id', 'name', 'sale_price', 'category_id'])
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->sale_price, 'category_id' => $p->category_id]),
            'categories' => \Workdo\ProductService\Models\ProductServiceCategory::where('created_by', creatorId())->orderBy('name')->get(['id', 'name']),
            'canCharge' => Auth::user()->can('create-pos'),
        ]);
    }

    public function addItem(Request $request, PosKitchenOrder $kitchenOrder)
    {
        $this->guard();
        $order = $this->openOrder($kitchenOrder);
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $product = ProductServiceItem::where('created_by', creatorId())->where('is_active', true)->where('type', '!=', 'service')
            ->where('sale_price', '>', 0)->findOrFail($data['product_id']);
        $qty = $data['quantity'] ?? 1;

        $this->changeLines($order, function () use ($order, $product, $data, $qty) {
            $line = $order->items()->where('product_id', $product->id)->where('status', 'draft')->where('notes', $data['notes'] ?? null)->first();
            if ($line) {
                $line->update(['quantity' => min(99, $line->quantity + $qty)]);
            } else {
                $order->items()->create(['product_id' => $product->id, 'quantity' => $qty, 'notes' => $data['notes'] ?? null, 'status' => 'draft', 'created_by' => creatorId()]);
            }
        });

        return back();
    }

    /** Waiter edits a line that is not sent yet: quantity, note, or removes it. */
    public function updateItem(Request $request, PosKitchenOrder $kitchenOrder, PosKitchenOrderItem $item)
    {
        $this->guard();
        $order = $this->openOrder($kitchenOrder);
        abort_unless($item->kitchen_order_id === $order->id && $item->created_by == creatorId(), 404);
        abort_unless($item->status === 'draft', 422, __('This item was already sent to the kitchen.'));
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99'], 'notes' => ['nullable', 'string', 'max:255']]);
        // A note that is not sent stays; an empty one removes it.
        $notes = array_key_exists('notes', $data) ? $data['notes'] : $item->notes;
        $this->changeLines($order, fn () => (int) $data['quantity'] === 0 ? $item->delete() : $item->update(['quantity' => $data['quantity'], 'notes' => $notes]));

        return back();
    }

    /** A line already sent is cancelled (kept for the record, not billed). */
    public function cancelItem(PosKitchenOrder $kitchenOrder, PosKitchenOrderItem $item)
    {
        $this->guard();
        $order = $this->openOrder($kitchenOrder);
        abort_unless($item->kitchen_order_id === $order->id && $item->created_by == creatorId(), 404);
        abort_if(in_array($item->status, ['draft', 'cancelled'], true), 422);
        $this->changeLines($order, fn () => $item->update(['status' => 'cancelled']));

        return back();
    }

    public function send(PosKitchenOrder $kitchenOrder)
    {
        $this->guard();
        $order = $this->openOrder($kitchenOrder);
        $sent = $order->items()->where('status', 'draft')->update(['status' => 'sent', 'sent_at' => now()]);

        return back()->with($sent ? 'success' : 'error', $sent ? __('Sent to the kitchen.') : __('Nothing new to send.'));
    }

    public function cancel(PosKitchenOrder $kitchenOrder)
    {
        $this->guard();
        $order = $this->openOrder($kitchenOrder);
        DB::transaction(function () use ($order) {
            $order->items()->where('status', '!=', 'cancelled')->update(['status' => 'cancelled']);
            $order->update(['status' => PosKitchenOrder::CANCELLED]);
        });

        return redirect()->route('pos.floor')->with('success', __('The order was cancelled.'));
    }

    public function charge(PosKitchenOrder $kitchenOrder)
    {
        $this->guard();
        abort_unless(Auth::user()->can('create-pos'), 403);
        $order = $this->openOrder($kitchenOrder);
        if (! $order->items()->where('status', '!=', 'cancelled')->exists()) {
            return back()->with('error', __('The order has no items to bill.'));
        }

        return redirect()->route('pos.create', ['kitchen_order' => $order->id]);
    }

    public function board()
    {
        $this->guard('view-pos-kitchen-screen');

        return Inertia::render('Pos/Restaurant/Kitchen', ['tickets' => $this->tickets()]);
    }

    /** The lines the kitchen still has to make, per order, oldest first. */
    private function tickets()
    {
        return PosKitchenOrder::where('created_by', creatorId())->where('status', PosKitchenOrder::OPEN)
            ->whereHas('items', fn ($q) => $q->whereIn('status', ['sent', 'preparing', 'ready']))
            ->with(['table:id,name', 'items' => fn ($q) => $q->whereIn('status', ['sent', 'preparing', 'ready'])->orderBy('sent_at')->with('product:id,name')])
            ->get()->map(fn ($o) => [
                'id' => $o->id, 'number' => $o->order_number, 'table' => $o->table?->name,
                'since' => optional($o->items->min('sent_at'))->toIso8601String(),
                'items' => $o->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->product->name ?? '-', 'quantity' => $i->quantity, 'notes' => $i->notes, 'status' => $i->status])->values(),
            ])->sortBy('since')->values();
    }

    /** sent -> preparing -> ready (kitchen), ready -> served (waiter). One step at a time, never backwards. */
    public function advance(Request $request, PosKitchenOrderItem $item)
    {
        abort_unless(Auth::user()->can('view-pos-kitchen-screen') || Auth::user()->can('manage-pos-kitchen'), 403);
        abort_unless($item->created_by == creatorId(), 404);
        $next = ['sent' => 'preparing', 'preparing' => 'ready', 'ready' => 'served'][$item->status] ?? null;
        abort_unless($next && $item->order?->status === PosKitchenOrder::OPEN, 422);
        $item->update(['status' => $next]);

        return back();
    }
}
