<?php

namespace App\Services\Workspace;

use App\Models\HelpdeskTicket;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\Expense;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Pos\Models\Pos;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\Quotation\Models\SalesQuotation;

/**
 * Live numbers for the workspace Home and the Sales, Purchases and Inventory dashboards.
 *
 * Every figure is a count or a sum for the user's own company, is only produced when the user has the permission of the
 * page that lists it (and, for add-on apps, the app is active for the company's plan), and is limited the same way that
 * page limits its list ("any" records or only the user's own). Nothing here writes data.
 */
class WorkspaceInsights
{
    private int $tenant;
    private array $active = [];

    public function __construct(private User $user)
    {
        // Same rule as the creatorId() helper: a company is its own tenant, everyone else belongs to the company that created them.
        $this->tenant = in_array($user->type, ['superadmin', 'company'], true) ? (int) $user->id : (int) $user->created_by;
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    private function can(string $permission): bool
    {
        return $this->user->can($permission);
    }

    /** The add-on app is switched on for this company (core pages are always on). */
    private function appActive(string $module): bool
    {
        return $this->active[$module] ??= (bool) Module_is_active($module, $this->user->id);
    }

    /** Limit a query like the matching list page: every record of the company, or only the user's own. */
    private function scoped(Builder $query, string $anyPermission, string $ownPermission, string $ownerColumn = 'creator_id'): Builder
    {
        if ($this->can($anyPermission)) {
            return $query->where('created_by', $this->tenant);
        }
        if ($this->can($ownPermission)) {
            return $query->where('created_by', $this->tenant)->where($ownerColumn, $this->user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    private function salesInvoices(): Builder
    {
        $query = SalesInvoice::query();
        if ($this->can('manage-any-sales-invoices')) {
            return $query->where('created_by', $this->tenant);
        }
        if ($this->can('manage-own-sales-invoices')) {
            return $query->where('created_by', $this->tenant)->where(function ($q) {
                $q->where('creator_id', $this->user->id)->orWhere('customer_id', $this->user->id);
            });
        }

        return $query->whereRaw('1 = 0');
    }

    private function purchaseInvoices(): Builder
    {
        return $this->scoped(PurchaseInvoice::query(), 'manage-any-purchase-invoices', 'manage-own-purchase-invoices');
    }

    private function purchaseOrders(): Builder
    {
        $query = PurchaseOrder::query()->where('created_by', $this->tenant);
        if (!$this->can('manage-any-purchase-orders')) {
            $query->where('creator_id', $this->user->id);
        }

        return $query;
    }

    /** Amounts of foreign-currency documents counted in the company currency, like the reports do. */
    private function base(string $column): string
    {
        return "COALESCE({$column}, 0) * COALESCE(NULLIF(exchange_rate, 0), 1)";
    }

    /** Quantity on hand of an item across all warehouses (same expression as the Stock page). */
    private const ON_HAND = '(SELECT COALESCE(SUM(warehouse_stocks.quantity), 0) FROM warehouse_stocks WHERE warehouse_stocks.product_id = product_service_items.id)';

    private function stockItems(): Builder
    {
        return ProductServiceItem::query()->where('created_by', $this->tenant)->where('type', '!=', 'service');
    }

    private function outOfStockCount(): int
    {
        return $this->stockItems()->whereRaw(self::ON_HAND . ' <= 0')->count();
    }

    private function receivable(): Builder
    {
        return $this->salesInvoices()->whereIn('status', SalesInvoice::RECEIVABLE_STATUSES)->where('balance_amount', '>', 0);
    }

    private function payable(): Builder
    {
        return $this->purchaseInvoices()->whereIn('status', PurchaseInvoice::PAYABLE_STATUSES)->where('balance_amount', '>', 0);
    }

    // ---------------------------------------------------------------- Home

    /**
     * Things waiting for the user. Only items with something to do are returned.
     *
     * @return array<int, array{key: string, app: string, label: string, count: int, href: string, tone: string}>
     */
    public function attention(): array
    {
        $items = [];
        $add = function (string $key, string $app, string $label, int $count, string $href, string $tone = 'amber') use (&$items) {
            if ($count > 0) {
                $items[] = compact('key', 'app', 'label', 'count', 'href', 'tone');
            }
        };

        if ($this->appActive('Account') && $this->can('approve-expenses')) {
            $count = $this->scoped(Expense::query(), 'manage-any-expenses', 'manage-own-expenses')->where('status', 'draft')->count();
            $add('expenses', 'accounting', 'Expenses waiting for approval', $count, route('account.expenses.index', ['status' => 'draft']));
        }

        if ($this->appActive('Hrm') && $this->can('manage-leave-applications')) {
            $query = LeaveApplication::query();
            if ($this->can('manage-any-leave-applications')) {
                $query->where('created_by', $this->tenant);
            } elseif ($this->can('manage-own-leave-applications')) {
                $query->where('created_by', $this->tenant)->where(function ($q) {
                    $q->where('creator_id', $this->user->id)->orWhere('employee_id', $this->user->id);
                });
            } else {
                $query->whereRaw('1 = 0');
            }
            $add('leave', 'hr', 'Leave requests waiting for a decision', $query->where('status', 'pending')->count(), route('hrm.leave-applications.index', ['status' => 'pending']));
        }

        if ($this->can('manage-sales-invoices')) {
            $add('overdue-invoices', 'sales', 'Sales invoices past their due date', $this->salesInvoices()->overdueReceivable()->count(), route('sales-invoices.index', ['view' => 'overdue']), 'rose');
        }

        if ($this->appActive('ProductService') && $this->can('manage-stock')) {
            $add('out-of-stock', 'inventory', 'Items out of stock', $this->outOfStockCount(), route('product-service.stock.index', ['view' => 'out']), 'rose');
        }

        if ($this->can('manage-helpdesk-tickets')) {
            $open = HelpdeskTicket::query()->visibleTo($this->user)->whereIn('status', ['open', 'in_progress', 'waiting_internal'])->count();
            $add('tickets', 'helpdesk', 'Open support tickets', $open, route('helpdesk-tickets.index'), 'blue');
        }

        if ($this->appActive('Pos') && $this->can('manage-pos-orders')) {
            $voided = Pos::query()->where('created_by', $this->tenant)->whereNotNull('voided_at')->whereDate('voided_at', today())->count();
            $add('voided-sales', 'pos', 'POS sales voided today', $voided, route('pos.orders'), 'amber');
        }

        return $items;
    }

    /**
     * Up to four key numbers. `kind` tells the page how to show the value (money in the company currency, or a plain number).
     *
     * @return array<int, array{key: string, label: string, value: float|int, kind: string, href: string}>
     */
    public function figures(): array
    {
        $figures = [];

        if ($this->appActive('Pos') && $this->can('manage-pos-orders')) {
            $net = Pos::query()->join('pos_payments', 'pos_payments.pos_id', '=', 'pos.id')
                ->where('pos.created_by', $this->tenant)->where('pos.status', 'completed')->whereDate('pos.pos_date', today())
                ->sum('pos_payments.discount_amount');
            $figures[] = ['key' => 'pos-today', 'label' => 'POS sales today', 'value' => round((float) $net, 2), 'kind' => 'money', 'href' => route('pos.orders')];
        }

        if ($this->can('manage-sales-invoices')) {
            $month = $this->salesInvoices()->whereIn('status', ['posted', 'partial', 'paid', 'overdue'])
                ->whereBetween('invoice_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum(DB::raw($this->base('total_amount')));
            $figures[] = ['key' => 'invoiced-month', 'label' => 'Invoiced this month', 'value' => round((float) $month, 2), 'kind' => 'money', 'href' => route('sales-invoices.index')];

            $owed = $this->receivable()->sum(DB::raw($this->base('balance_amount')));
            $figures[] = ['key' => 'owed-to-us', 'label' => 'Customers owe you', 'value' => round((float) $owed, 2), 'kind' => 'money', 'href' => route('sales-invoices.index', ['view' => 'overdue'])];
        }

        if ($this->can('manage-purchase-invoices')) {
            $owe = $this->payable()->sum(DB::raw($this->base('balance_amount')));
            $figures[] = ['key' => 'we-owe', 'label' => 'You owe vendors', 'value' => round((float) $owe, 2), 'kind' => 'money', 'href' => route('purchase-invoices.index')];
        }

        return array_slice($figures, 0, 4);
    }

    // ---------------------------------------------------------------- Dashboards

    /** @return array{cards: array, lists: array, shortcuts: array} */
    public function sales(): array
    {
        $cards = [];
        $lists = [];

        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $cards[] = ['label' => 'Invoiced this month', 'kind' => 'money', 'tone' => 'blue', 'icon' => 'receipt',
            'value' => round((float) $this->salesInvoices()->whereIn('status', ['posted', 'partial', 'paid', 'overdue'])->whereBetween('invoice_date', $month)->sum(DB::raw($this->base('total_amount'))), 2)];
        $cards[] = ['label' => 'Customers owe you', 'kind' => 'money', 'tone' => 'amber', 'icon' => 'wallet',
            'value' => round((float) $this->receivable()->sum(DB::raw($this->base('balance_amount'))), 2)];
        $cards[] = ['label' => 'Past their due date', 'kind' => 'number', 'tone' => 'rose', 'icon' => 'alert', 'highlight' => true,
            'value' => $this->salesInvoices()->overdueReceivable()->count()];

        if ($this->appActive('Quotation') && $this->can('manage-quotations')) {
            $open = $this->scoped(SalesQuotation::query(), 'manage-any-quotations', 'manage-own-quotations')->whereIn('status', ['draft', 'sent'])->where('converted_to_invoice', false)->count();
            $cards[] = ['label' => 'Quotations waiting for a reply', 'kind' => 'number', 'tone' => 'violet', 'icon' => 'file', 'value' => $open];
        } elseif ($this->appActive('Account') && $this->can('manage-customer-payments')) {
            $received = $this->scoped(CustomerPayment::query(), 'manage-any-customer-payments', 'manage-own-customer-payments')->where('status', 'cleared')
                ->whereBetween('payment_date', $month)->sum(DB::raw($this->base('payment_amount')));
            $cards[] = ['label' => 'Payments received this month', 'kind' => 'money', 'tone' => 'emerald', 'icon' => 'wallet', 'value' => round((float) $received, 2)];
        }

        $recent = $this->salesInvoices()->with('customer:id,name')->latest('invoice_date')->latest('id')->limit(6)->get();
        $lists[] = ['title' => 'Latest invoices', 'link' => route('sales-invoices.index'), 'empty' => 'No invoices yet.', 'rows' => $recent->map(fn ($i) => [
            'title' => $i->invoice_number, 'subtitle' => $i->customer?->name, 'amount' => (float) $i->total_amount, 'currency' => $i->currency_code,
            'status' => $i->status, 'date' => $i->invoice_date?->toDateString(), 'href' => route('sales-invoices.show', $i->id),
        ])->values()->all()];

        $late = $this->salesInvoices()->overdueReceivable()->with('customer:id,name')->orderBy('due_date')->limit(6)->get();
        $lists[] = ['title' => 'Oldest unpaid, past due', 'link' => route('sales-invoices.index', ['view' => 'overdue']), 'empty' => 'Nothing is past its due date.', 'rows' => $late->map(fn ($i) => [
            'title' => $i->invoice_number, 'subtitle' => $i->customer?->name, 'amount' => (float) $i->balance_amount, 'currency' => $i->currency_code,
            'status' => 'overdue', 'date' => $i->due_date?->toDateString(), 'href' => route('sales-invoices.show', $i->id),
        ])->values()->all()];

        return ['cards' => $cards, 'lists' => $lists, 'shortcuts' => $this->shortcuts([
            ['New invoice', 'sales-invoices.create', 'create-sales-invoices', null],
            ['New quotation', 'quotations.index', 'create-quotations', 'Quotation'],
            ['Receive a payment', 'account.customer-payments.index', 'create-customer-payments', 'Account'],
            ['Customers', 'account.customers.index', 'manage-customers', 'Account'],
        ])];
    }

    /** @return array{cards: array, lists: array, shortcuts: array} */
    public function purchases(): array
    {
        $cards = [];
        $lists = [];
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

        $cards[] = ['label' => 'You owe vendors', 'kind' => 'money', 'tone' => 'amber', 'icon' => 'wallet',
            'value' => round((float) $this->payable()->sum(DB::raw($this->base('balance_amount'))), 2)];
        $cards[] = ['label' => 'Bills past their due date', 'kind' => 'number', 'tone' => 'rose', 'icon' => 'alert', 'highlight' => true,
            'value' => $this->purchaseInvoices()->whereIn('status', PurchaseInvoice::PAYABLE_STATUSES)->where('balance_amount', '>', 0)->whereDate('due_date', '<', today())->count()];
        $cards[] = ['label' => 'Billed this month', 'kind' => 'money', 'tone' => 'blue', 'icon' => 'receipt',
            'value' => round((float) $this->purchaseInvoices()->whereIn('status', ['posted', 'partial', 'paid', 'overdue'])->whereBetween('invoice_date', $month)->sum(DB::raw($this->base('total_amount'))), 2)];

        $orders = $this->appActive('PurchaseOrder') && $this->can('manage-purchase-orders');
        if ($orders) {
            $cards[] = ['label' => 'Orders waiting for approval', 'kind' => 'number', 'tone' => 'violet', 'icon' => 'file',
                'value' => $this->purchaseOrders()->where('order_status', 'pending_approval')->count()];
        }

        $recent = $this->purchaseInvoices()->with('vendor:id,name')->latest('invoice_date')->latest('id')->limit(6)->get();
        $lists[] = ['title' => 'Latest bills', 'link' => route('purchase-invoices.index'), 'empty' => 'No bills yet.', 'rows' => $recent->map(fn ($i) => [
            'title' => $i->invoice_number, 'subtitle' => $i->vendor?->name, 'amount' => (float) $i->total_amount, 'currency' => $i->currency_code,
            'status' => $i->status, 'date' => $i->invoice_date?->toDateString(), 'href' => route('purchase-invoices.show', $i->id),
        ])->values()->all()];

        if ($orders) {
            $late = $this->purchaseOrders()->whereNotIn('order_status', ['closed', 'cancelled', 'rejected'])->whereNotNull('expected_delivery_date')
                ->whereDate('expected_delivery_date', '<', today())->with('vendor:id,name')->orderBy('expected_delivery_date')->limit(6)->get();
            $lists[] = ['title' => 'Late deliveries', 'link' => route('purchase-orders.index'), 'empty' => 'No late deliveries.', 'rows' => $late->map(fn ($o) => [
                'title' => $o->purchase_order_number, 'subtitle' => $o->vendor?->name, 'amount' => (float) $o->total_amount, 'currency' => $o->currency_code ?? null,
                'status' => $o->order_status, 'date' => $o->expected_delivery_date?->toDateString(), 'href' => route('purchase-orders.show', $o->id),
            ])->values()->all()];
        } else {
            $overdue = $this->purchaseInvoices()->whereIn('status', PurchaseInvoice::PAYABLE_STATUSES)->where('balance_amount', '>', 0)->whereDate('due_date', '<', today())
                ->with('vendor:id,name')->orderBy('due_date')->limit(6)->get();
            $lists[] = ['title' => 'Oldest unpaid, past due', 'link' => route('purchase-invoices.index'), 'empty' => 'Nothing is past its due date.', 'rows' => $overdue->map(fn ($i) => [
                'title' => $i->invoice_number, 'subtitle' => $i->vendor?->name, 'amount' => (float) $i->balance_amount, 'currency' => $i->currency_code,
                'status' => 'overdue', 'date' => $i->due_date?->toDateString(), 'href' => route('purchase-invoices.show', $i->id),
            ])->values()->all()];
        }

        return ['cards' => $cards, 'lists' => $lists, 'shortcuts' => $this->shortcuts([
            ['New bill', 'purchase-invoices.create', 'create-purchase-invoices', null],
            ['New purchase order', 'purchase-orders.create', 'create-purchase-orders', 'PurchaseOrder'],
            ['Pay a vendor', 'account.vendor-payments.index', 'create-vendor-payments', 'Account'],
            ['Vendors', 'account.vendors.index', 'manage-vendors', 'Account'],
        ])];
    }

    /** @return array{cards: array, lists: array, shortcuts: array} */
    public function inventory(): array
    {
        $cards = [];
        $lists = [];
        $stockPage = $this->can('manage-stock');

        $cards[] = ['label' => 'Items kept in stock', 'kind' => 'number', 'tone' => 'emerald', 'icon' => 'boxes', 'value' => $this->stockItems()->count()];
        $cards[] = ['label' => 'Out of stock', 'kind' => 'number', 'tone' => 'rose', 'icon' => 'alert', 'highlight' => true, 'value' => $this->outOfStockCount()];

        // What the stock on hand cost to buy (items with a negative balance are not counted).
        $value = DB::table('warehouse_stocks')->join('product_service_items as items', 'items.id', '=', 'warehouse_stocks.product_id')
            ->where('items.created_by', $this->tenant)->where('items.type', '!=', 'service')->where('warehouse_stocks.quantity', '>', 0)
            ->sum(DB::raw('warehouse_stocks.quantity * COALESCE(items.purchase_price, 0)'));
        $cards[] = ['label' => 'Stock value at cost', 'kind' => 'money', 'tone' => 'blue', 'icon' => 'wallet', 'value' => round((float) $value, 2)];

        if ($this->can('manage-products')) {
            $cards[] = ['label' => 'Recipes in use', 'kind' => 'number', 'tone' => 'violet', 'icon' => 'file',
                'value' => Recipe::query()->where('created_by', $this->tenant)->where('is_active', true)->count()];
        }

        if ($stockPage) {
            $empty = $this->stockItems()->select('id', 'name', 'sku')->selectRaw(self::ON_HAND . ' as on_hand')->whereRaw(self::ON_HAND . ' <= 0')->orderBy('name')->limit(6)->get();
            $lists[] = ['title' => 'Out of stock', 'link' => route('product-service.stock.index', ['view' => 'out']), 'empty' => 'Everything is in stock.', 'rows' => $empty->map(fn ($i) => [
                'title' => $i->name, 'subtitle' => $i->sku, 'amount' => null, 'currency' => null, 'status' => 'out', 'date' => null,
                'quantity' => (float) $i->on_hand, 'href' => route('product-service.stock.index', ['search' => $i->name]),
            ])->values()->all()];

            $moves = StockMovement::query()->where('stock_movements.created_by', $this->tenant)
                ->join('product_service_items as items', 'items.id', '=', 'stock_movements.product_id')
                ->orderByDesc('stock_movements.movement_date')->orderByDesc('stock_movements.id')->limit(6)
                ->get(['items.name', 'stock_movements.movement_type', 'stock_movements.quantity', 'stock_movements.movement_date']);
            $lists[] = ['title' => 'Latest stock movements', 'link' => route('product-service.stock.movements'), 'empty' => 'No stock movements yet.', 'rows' => $moves->map(fn ($m) => [
                'title' => $m->name, 'subtitle' => str_replace('_', ' ', (string) $m->movement_type), 'amount' => null, 'currency' => null,
                'status' => (string) $m->movement_type, 'date' => $m->movement_date?->toDateString(), 'quantity' => (float) $m->quantity,
                'href' => route('product-service.stock.movements'),
            ])->values()->all()];
        }

        return ['cards' => $cards, 'lists' => $lists, 'shortcuts' => $this->shortcuts([
            ['Stock on hand', 'product-service.stock.index', 'manage-stock', null],
            ['Stock movements', 'product-service.stock.movements', 'manage-stock', null],
            ['Recipes', 'product-service.recipes.index', 'manage-products', null],
            ['Products', 'product-service.products.index', 'manage-products', null],
            ['Warehouses', 'warehouses.index', 'manage-warehouses', null],
        ])];
    }

    /**
     * Shortcut buttons the user may use: [label, route name, permission, add-on app or null].
     *
     * @return array<int, array{label: string, href: string}>
     */
    private function shortcuts(array $candidates): array
    {
        $out = [];
        foreach ($candidates as [$label, $route, $permission, $module]) {
            if ($this->can($permission) && ($module === null || $this->appActive($module))) {
                $out[] = ['label' => $label, 'href' => route($route)];
            }
        }

        return $out;
    }
}
