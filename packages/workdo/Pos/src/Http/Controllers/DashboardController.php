<?php

namespace Workdo\Pos\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosReturn;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\ProductService\Models\ProductServiceItem;
use App\Models\User;
use Carbon\Carbon;
use Workdo\Pos\Models\PosPayment;
use Workdo\Pos\Models\PosItem;

class DashboardController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-pos-dashboard')) {
            $user = Auth::user();
            $userType = $user->type;

            // Route to appropriate dashboard based on user type
            switch ($userType) {
                case 'company':
                    return $this->companyDashboard();
                case 'client':
                default:
                    return $this->clientDashboard();
            }
        }
    }

    private function companyDashboard()
    {
        $creatorId = creatorId();
        $today = Carbon::today();
        $thisWeek = Carbon::now()->startOfWeek();
        $thisMonth = Carbon::now()->startOfMonth();

        // Sales Analytics, dated by the sale date (pos_date), not the date the sale was entered.
        $salesBetween = fn (Carbon $from, Carbon $to) => DB::table('pos_payments')
            ->join('pos', 'pos_payments.pos_id', '=', 'pos.id')
            ->where('pos.created_by', $creatorId)
            ->where('pos.status', 'completed')
            ->whereBetween('pos.pos_date', [$from->toDateString(), $to->toDateString()])
            ->sum('pos_payments.discount_amount');

        $todaySales = $salesBetween($today, $today);
        $weekSales = $salesBetween($thisWeek, $today);
        $monthSales = $salesBetween($thisMonth, $today);

        $completedSales = fn () => PosPayment::where('created_by', $creatorId)
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'));
        $totalSales = $completedSales()->count();
        $totalRevenue = $completedSales()->sum('discount_amount');
        $avgTransaction = $totalSales > 0 ? $totalRevenue / $totalSales : 0;
        $soldItems = PosItem::where('created_by', $creatorId)->sum('quantity');

        // Product Stats
        $totalProducts = ProductServiceItem::where('created_by', $creatorId)
            ->where('type', '!=', 'service')
            ->count();

        $returnSubquery = DB::table('pos_return_items')
            ->join('pos_returns', 'pos_return_items.return_id', '=', 'pos_returns.id')
            ->where('pos_returns.created_by', $creatorId)
            ->whereIn('pos_returns.status', ['approved', 'completed'])
            ->select('pos_return_items.product_id')
            ->selectRaw('SUM(pos_return_items.return_quantity) as total_return_quantity')
            ->selectRaw('SUM(pos_return_items.total_amount) as total_return_amount')
            ->groupBy('pos_return_items.product_id');

        // Top Products
        $topProducts = DB::table('pos_items')
            ->join('pos', 'pos_items.pos_id', '=', 'pos.id')
            ->join('product_service_items', 'pos_items.product_id', '=', 'product_service_items.id')
            ->leftJoinSub($returnSubquery, 'returns', function ($join) {
                $join->on('pos_items.product_id', '=', 'returns.product_id');
            })
            ->where('pos.created_by', $creatorId)
            ->where('pos.status', 'completed')
            ->select(
                'product_service_items.name',
                'product_service_items.image',
                DB::raw('GREATEST(SUM(pos_items.quantity) - IFNULL(returns.total_return_quantity, 0), 0) as total_quantity'),
                DB::raw('GREATEST(SUM(pos_items.total_amount) - IFNULL(returns.total_return_amount, 0), 0) as total_revenue')
            )
            ->groupBy('pos_items.product_id', 'product_service_items.name', 'product_service_items.image', 'returns.total_return_quantity', 'returns.total_return_amount')
            ->orderBy('total_quantity', 'desc')
            ->limit(5)
            ->get();

        // Recent Sales
        $recentSales = Pos::with(['customer:id,name', 'warehouse:id,name', 'items.product:id,name,sku,image'])
            ->where('created_by', $creatorId)
            ->latest('pos_date')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(function ($sale) {
                $payment = PosPayment::where('pos_id', $sale->id)->first();
                $sale->total = $payment ? $payment->discount_amount : 0;
                $sale->product_name = $sale->items->first()?->product?->name ?? __('Multiple Items');
                $sale->product_image = $sale->items->first()?->product?->image;
                $sale->items_count = $sale->items->count();
                return $sale;
            });

        $weeklyTopCustomers = DB::table('pos')
            ->join('users', 'pos.customer_id', '=', 'users.id')
            ->leftJoin('pos_payments', 'pos.id', '=', 'pos_payments.pos_id')
            ->where('pos.created_by', $creatorId)
            ->where('pos.created_at', '>=', $thisWeek)
            ->whereNotNull('pos.customer_id')
            ->select('users.id', 'users.name', 'users.email', 'users.avatar')
            ->selectRaw('COUNT(DISTINCT pos.id) as orders_count')
            ->selectRaw('COALESCE(SUM(pos_payments.discount_amount), 0) as total_spent')
            ->groupBy('users.id', 'users.name', 'users.email', 'users.avatar')
            ->orderByDesc('orders_count')
            ->limit(5)
            ->get();

        // Customer Stats
        $totalCustomers = User::whereHas('roles', function ($query) {
            $query->where('name', 'client');
        })->where('created_by', $creatorId)->count();

        $walkInSales = Pos::where('created_by', $creatorId)
            ->whereNull('customer_id')
            ->count();
        $registeredCustomerSales = Pos::where('created_by', $creatorId)
            ->whereNotNull('customer_id')
            ->count();
        $completedSales = Pos::where('created_by', $creatorId)->where('status', 'completed')->count();
        $pendingSales = Pos::where('created_by', $creatorId)->where('status', 'pending')->count();
        $cancelledSales = Pos::where('created_by', $creatorId)->where('status', 'cancelled')->count();

        // Returns Stats
        $totalReturns = PosReturn::where('created_by', $creatorId)->count();
        $returnsAmount = PosReturn::where('created_by', $creatorId)
            ->whereIn('status', ['approved', 'completed'])
            ->sum('total_amount');

        // Recent Returns
        $recentReturns = PosReturn::with(['customer:id,name'])
            ->where('created_by', $creatorId)
            ->latest()
            ->limit(5)
            ->get();

        // Last 10 days sales report
        $last10DaysSales = [];
        for ($i = 9; $i >= 0; $i--) {
            $date = Carbon::today()->subDays($i);
            $dailySales = $salesBetween($date, $date);
            $last10DaysSales[] = [
                'date' => $date->format('M d'),
                'sales' => $dailySales,
                'orders' => Pos::where('created_by', $creatorId)->whereDate('created_at', $date)->count(),
            ];
        }

        // Out of stock products warehouse wise
        $outOfStockProductsList = ProductServiceItem::where('created_by', $creatorId)
            ->where('type', '!=', 'service')
            ->with(['warehouseStocks.warehouse'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->flatMap(function ($product) {
                return $product->warehouseStocks
                    ->filter(function ($stock) {
                        return $stock->quantity == 0;
                    })
                    ->map(function ($stock) use ($product) {
                        return [
                            'product_name' => $product->name,
                            'sku' => $product->sku ?? 'N/A',
                            'warehouse_name' => $stock->warehouse->name ?? 'Unknown',
                            'stock' => $stock->quantity,
                            'image' => $product->image ?? null
                        ];
                    });
            })
            ->values();

        // Billing Counter wise daily sales data (Today)
        $counterWiseSales = PosBillingCounter::where('created_by', $creatorId)
            ->where('status', true)
            ->get()
            ->map(function ($counter) use ($creatorId, $today) {
                // Same rule as the cards above: completed sales only, dated by the sale date.
                $todaySales = Pos::where('billing_counter_id', $counter->id)
                    ->where('created_by', $creatorId)
                    ->where('status', 'completed')
                    ->whereDate('pos_date', $today)
                    ->count();

                $todayRevenue = DB::table('pos_payments')
                    ->join('pos', 'pos_payments.pos_id', '=', 'pos.id')
                    ->where('pos.billing_counter_id', $counter->id)
                    ->where('pos.created_by', $creatorId)
                    ->where('pos.status', 'completed')
                    ->whereDate('pos.pos_date', $today)
                    ->sum('pos_payments.discount_amount');

                return [
                    'counter_name' => $counter->name,
                    'counter_code' => $counter->code,
                    'today_sales' => $todaySales,
                    'today_revenue' => $todayRevenue,
                ];
            });
        return Inertia::render('Pos/Dashboard/Index', [
            'stats' => [
                'today_sales' => $todaySales,
                'week_sales' => $weekSales,
                'month_sales' => $monthSales,
                'total_sales' => $totalSales,
                'total_revenue' => $totalRevenue,
                'avg_transaction' => $avgTransaction,
                'total_products' => $totalProducts,
                'total_customers' => $totalCustomers,
                'walk_in_sales' => $walkInSales,
                'registered_customer_sales' => $registeredCustomerSales,
                'completed_sales' => $completedSales,
                'pending_sales' => $pendingSales,
                'cancelled_sales' => $cancelledSales,
                'total_returns' => $totalReturns,
                'returns_amount' => $returnsAmount,
                'sold_items' => $soldItems,
            ],
            'topProducts' => $topProducts,
            'recentSales' => $recentSales,
            'recentReturns' => $recentReturns,
            'last10DaysSales' => $last10DaysSales,
            'outOfStockProductsList' => $outOfStockProductsList,
            'counterWiseSales' => $counterWiseSales,
            'weeklyTopCustomers' => $weeklyTopCustomers,

        ]);
    }
    private function clientDashboard()
    {
        $userId = Auth::id();
        $creatorId = creatorId();

        // Client's purchase stats
        $clientSales = Pos::where('customer_id', $userId)
            ->where('created_by', $creatorId)
            ->with(['items.product'])
            ->get();

        $totalPurchases = $clientSales->count();
        $totalSpent = $clientSales->sum(function ($sale) {
            return $sale->items->sum('total_amount');
        });
        $avgOrderValue = $totalPurchases > 0 ? $totalSpent / $totalPurchases : 0;
        $totalUnits = $clientSales->sum(fn ($sale) => $sale->items->sum('quantity'));
        $uniqueProducts = $clientSales->flatMap->items->pluck('product_id')->unique()->count();
        $clientReturns = PosReturn::where('customer_id', $userId)->where('created_by', $creatorId);
        $totalReturns = (clone $clientReturns)->count();
        $returnedAmount = (clone $clientReturns)->whereIn('status', ['approved', 'completed'])->sum('total_amount');

        // Recent purchases
        $recentPurchases = Pos::where('customer_id', $userId)
            ->where('created_by', $creatorId)
            ->with(['warehouse:id,name', 'items.product:id,name,sku,image'])
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($sale) {
                $sale->total = $sale->items->sum('total_amount');
                $sale->product_name = $sale->items->first()?->product?->name ?? __('Multiple Items');
                $sale->product_image = $sale->items->first()?->product?->image;
                $sale->items_count = $sale->items->count();
                return $sale;
            });

        // Purchased products
        $purchasedProducts = PosItem::whereHas('sale', function ($query) use ($userId, $creatorId) {
            $query->where('customer_id', $userId)->where('created_by', $creatorId);
        })
            ->with('product')
            ->get()
            ->groupBy('product_id')
            ->map(function ($items) {
                $product = $items->first()->product;
                return [
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'image' => $product->image,
                    'total_quantity' => $items->sum('quantity'),
                    'total_spent' => $items->sum('total_amount'),
                    'orders_count' => $items->pluck('pos_id')->unique()->count()
                ];
            })
            ->sortByDesc('total_spent')
            ->take(10)
            ->values();

        // Daily spending for last 10 days
        $monthlySpending = [];
        for ($i = 9; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $spending = PosItem::whereHas('sale', function ($query) use ($userId, $creatorId) {
                $query->where('customer_id', $userId)->where('created_by', $creatorId);
            })
                ->whereDate('created_at', $date)
                ->sum('total_amount');
            $monthlySpending[] = [
                'month' => $date->format('M d'),
                'spending' => $spending
            ];
        }

        return Inertia::render('Pos/Dashboard/ClientDashboard', [
            'stats' => [
                'total_purchases' => $totalPurchases,
                'total_spent' => $totalSpent,
                'avg_order_value' => $avgOrderValue,
                'total_units' => $totalUnits,
                'unique_products' => $uniqueProducts,
                'total_returns' => $totalReturns,
                'returned_amount' => $returnedAmount,
            ],
            'recentPurchases' => $recentPurchases,
            'purchasedProducts' => $purchasedProducts,
            'monthlySpending' => $monthlySpending,
        ]);
    }
}
