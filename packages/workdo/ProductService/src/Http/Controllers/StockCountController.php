<?php

namespace Workdo\ProductService\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\StockCount;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\StockCountPolicy;
use Workdo\ProductService\Services\StockCountService;

/** Stock counts (Shakir Part C stage C4, PROVISIONAL; every action needs the company switch on). */
class StockCountController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('manage-stock-counts'), 403);
        $counts = StockCount::with('warehouse:id,name')->withCount('lines')->where('created_by', creatorId())
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('count_date')->orderByDesc('id')->paginate($request->integer('per_page', 15))->withQueryString();

        return Inertia::render('ProductService/StockCounts/Index', [
            'counts' => $counts,
            'filters' => $request->only(['status']),
            'enabled' => StockCountPolicy::enabled(),
            'posting' => StockCountPolicy::posting(),
            'canCreate' => Auth::user()->can('create-stock-counts'),
            'canSettings' => $this->canSettings(),
        ]);
    }

    public function create()
    {
        $this->ensureEnabled();
        abort_unless(Auth::user()->can('create-stock-counts'), 403);

        return Inertia::render('ProductService/StockCounts/Create', [
            'warehouses' => Warehouse::where('created_by', creatorId())->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => ProductServiceItem::where('created_by', creatorId())->where('type', 'product')->orderBy('name')->get(['id', 'name', 'sku']),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request, StockCountService $service)
    {
        $this->ensureEnabled();
        abort_unless(Auth::user()->can('create-stock-counts'), 403);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('created_by', creatorId())],
            'count_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'request_token' => ['nullable', 'string', 'max:64'],
        ]);
        $count = $service->create($data, Auth::id());

        return redirect()->route('product-service.stock-counts.show', $count)->with('success', __('Stock count created. Enter the counted quantities.'));
    }

    public function show(StockCount $stockCount, StockCountService $service)
    {
        $this->authorizeCount($stockCount, 'manage-stock-counts');
        $stockCount->load(['warehouse:id,name', 'lines.product:id,name,sku,unit', 'creator:id,name', 'approver:id,name']);
        $open = in_array($stockCount->status, ['draft', 'submitted'], true);
        $preview = $open ? $service->preview($stockCount) : null;
        $accounts = ChartOfAccount::whereIn('id', collect($preview['journal'] ?? [])->pluck('account_id'))->get(['id', 'account_code', 'account_name'])->keyBy('id');
        $journals = JournalEntry::whereIn('id', array_filter([$stockCount->journal_entry_id, $stockCount->reversal_journal_id]))->get(['id', 'journal_number', 'journal_date', 'status']);

        return Inertia::render('ProductService/StockCounts/Show', [
            'count' => $stockCount->only(['id', 'count_number', 'count_date', 'status', 'notes', 'valuation_method', 'posting_mode', 'reverse_reason', 'cancel_reason'])
                + ['warehouse' => $stockCount->warehouse?->name, 'creator' => $stockCount->creator?->name, 'approver' => $stockCount->approver?->name,
                    'approved_at' => optional($stockCount->approved_at)->toDateTimeString()],
            'lines' => $stockCount->lines->sortBy(fn ($line) => $line->product?->name)->values()->map(function ($line) use ($preview) {
                $live = collect($preview['lines'] ?? [])->firstWhere('line_id', $line->id);

                return [
                    'id' => $line->id, 'item' => $line->product?->name, 'sku' => $line->product?->sku, 'unit' => $line->product?->unit,
                    'counted' => $line->counted_quantity === null ? null : (float) $line->counted_quantity,
                    // Open counts show the stock now; approved counts show what was saved at approval.
                    'system' => $live ? $live['system'] : (float) $line->system_quantity,
                    'difference' => $live ? $live['difference'] : (float) $line->difference,
                    'unit_cost' => $live ? $live['unit_cost'] : ($line->unit_cost === null ? null : (float) $line->unit_cost),
                    'value' => $live ? $live['value'] : ($line->value === null ? null : (float) $line->value),
                ];
            }),
            'journalPreview' => collect($preview['journal'] ?? [])->map(fn ($row) => $row + ['account' => trim(($accounts[$row['account_id']]->account_code ?? '').' - '.($accounts[$row['account_id']]->account_name ?? ''))])->values(),
            'journals' => $journals,
            'method' => StockCountPolicy::METHODS[$stockCount->valuation_method ?? StockCountPolicy::valuation()] ?? '',
            'posting' => StockCountPolicy::posting(),
            'enabled' => StockCountPolicy::enabled(),
            'can' => [
                'edit' => Auth::user()->can('create-stock-counts'),
                'approve' => Auth::user()->can('approve-stock-counts'),
                'reverse' => Auth::user()->can('reverse-stock-counts'),
            ],
        ]);
    }

    public function saveCounts(Request $request, StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'create-stock-counts');
        $data = $request->validate(['counts' => ['required', 'array'], 'counts.*' => ['nullable', 'numeric', 'min:0']]);
        $service->saveCounts($stockCount, $data['counts']);

        return back()->with('success', __('Counted quantities saved.'));
    }

    public function submit(StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'create-stock-counts');
        $service->submit($stockCount, Auth::id());

        return back()->with('success', __('Stock count submitted for approval.'));
    }

    public function recount(StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'approve-stock-counts');
        $service->recount($stockCount);

        return back()->with('success', __('Stock count sent back for a recount.'));
    }

    public function approve(StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'approve-stock-counts');
        $service->approve($stockCount, Auth::id());

        return back()->with('success', __('Stock count approved. The stock now matches the count.'));
    }

    public function reverse(Request $request, StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'reverse-stock-counts');
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $service->reverse($stockCount, Auth::id(), $data['reason']);

        return back()->with('success', __('Stock count reversed.'));
    }

    public function cancel(Request $request, StockCount $stockCount, StockCountService $service)
    {
        $this->ensureEnabled();
        $this->authorizeCount($stockCount, 'create-stock-counts');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $service->cancel($stockCount, Auth::id(), $data['reason'] ?? null);

        return back()->with('success', __('Stock count cancelled.'));
    }

    public function settings()
    {
        abort_unless($this->canSettings(), 403);
        $company = creatorId();

        return Inertia::render('ProductService/StockCounts/Settings', [
            'settings' => [
                'enabled' => StockCountPolicy::enabled($company),
                'posting' => ProvisionalFeatures::on(StockCountPolicy::POSTING, $company),
                'valuation' => StockCountPolicy::valuation($company),
                'inventory_account_id' => (string) (company_setting(StockCountPolicy::INVENTORY_ACCOUNT, $company) ?: ''),
                'gain_account_id' => (string) (company_setting(StockCountPolicy::GAIN_ACCOUNT, $company) ?: ''),
                'loss_account_id' => (string) (company_setting(StockCountPolicy::LOSS_ACCOUNT, $company) ?: ''),
                'accept_inventory_difference' => false,
            ],
            'methods' => collect(StockCountPolicy::METHODS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'billInventoryAccountId' => (string) (StockCountPolicy::billInventoryAccountId($company) ?? ''),
            'accounts' => ChartOfAccount::where('created_by', $company)->where('is_active', true)->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name', 'normal_balance']),
        ]);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canSettings(), 403);
        $company = creatorId();
        $ids = ChartOfAccount::where('created_by', $company)->where('is_active', true)->pluck('id')->all();
        $posting = $request->boolean('posting');
        $data = $request->validate([
            'enabled' => ['boolean'],
            'posting' => ['boolean'],
            'valuation' => ['required', Rule::in(array_keys(StockCountPolicy::METHODS))],
            'inventory_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids)],
            'gain_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids), 'different:inventory_account_id'],
            'loss_account_id' => [Rule::requiredIf($posting), 'nullable', 'integer', Rule::in($ids), 'different:inventory_account_id'],
            'accept_inventory_difference' => ['boolean'],
        ], [], [
            'inventory_account_id' => __('inventory account'), 'gain_account_id' => __('count gain account'), 'loss_account_id' => __('count loss account'),
        ]);
        if ($posting && !$request->boolean('enabled')) {
            return back()->withErrors(['posting' => __('Switch stock counts on before posting count journals.')]);
        }
        if ($posting && ChartOfAccount::whereKey($data['inventory_account_id'])->value('normal_balance') !== 'debit') {
            return back()->withErrors(['inventory_account_id' => __('The inventory account must be an asset (debit) account.')]);
        }
        // Checked last, so a wrong account type gets its own message first.
        $billInventory = StockCountPolicy::billInventoryAccountId($company);
        if ($posting && $billInventory && (int) $data['inventory_account_id'] !== $billInventory && !$request->boolean('accept_inventory_difference')) {
            return back()->withErrors(['inventory_account_id' => __('Bills post stock lines to a different inventory account. Counting and billing would split inventory across two accounts. Choose the same account, or tick the box to accept the difference.')]);
        }

        ProvisionalFeatures::refuseSwitchOn($request->boolean('enabled'), $request->boolean('posting'));
        DB::transaction(function () use ($request, $data) {
            setSetting(StockCountPolicy::ENABLED, $request->boolean('enabled') ? 'on' : 'off');
            setSetting(StockCountPolicy::POSTING, $request->boolean('posting') ? 'on' : 'off');
            setSetting(StockCountPolicy::VALUATION, $data['valuation']);
            setSetting(StockCountPolicy::INVENTORY_ACCOUNT, (string) ($data['inventory_account_id'] ?? ''));
            setSetting(StockCountPolicy::GAIN_ACCOUNT, (string) ($data['gain_account_id'] ?? ''));
            setSetting(StockCountPolicy::LOSS_ACCOUNT, (string) ($data['loss_account_id'] ?? ''));
        });

        return back()->with('success', __('Stock count settings saved.'));
    }

    private function ensureEnabled(): void
    {
        abort_unless(StockCountPolicy::enabled(), 403, __('Stock counts are switched off for this company.'));
    }

    private function authorizeCount(StockCount $count, string $permission): void
    {
        abort_unless((int) $count->created_by === (int) creatorId(), 404);
        abort_unless(Auth::user()->can($permission), 403);
    }

    private function canSettings(): bool
    {
        return Auth::user()->type === 'company' || Auth::user()->can('manage-chart-of-accounts');
    }
}
