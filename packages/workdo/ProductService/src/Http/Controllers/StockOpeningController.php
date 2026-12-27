<?php

namespace Workdo\ProductService\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\ProvisionalFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\ProductService\Services\StockCosting;
use Workdo\ProductService\Services\StockOpening;

/** Finance phase 2 E1c (PROVISIONAL): opening valuation of stock outside the cost history, its GL tie-out and readiness. */
class StockOpeningController extends Controller
{
    public function __construct(private StockOpening $opening)
    {
    }

    public function index()
    {
        $company = $this->authorizeCosting();
        $snapshots = DB::table('stock_opening_snapshots')->where('created_by', $company)->orderByDesc('id')->limit(20)->get();
        $current = $snapshots->first(fn ($s) => in_array($s->status, ['draft', 'approved'], true));
        $lines = $current ? DB::table('stock_opening_snapshot_lines as l')
            ->join('product_service_items as p', 'p.id', '=', 'l.product_id')->leftJoin('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->where('l.snapshot_id', $current->id)->orderBy('p.name')->orderBy('w.name')
            ->get(['l.*', 'p.name as product', 'p.sku', 'p.purchase_price', 'w.name as warehouse']) : collect();

        return Inertia::render('ProductService/StockCounts/Opening', [
            'enabled' => StockCosting::enabled($company),
            'snapshots' => $snapshots,
            'current' => $current,
            'lines' => $lines,
            'totals' => $current ? $this->opening->totals($current->id) : null,
            'tieOut' => StockCosting::enabled($company) ? $this->opening->tieOut($company) : null,
            'readiness' => StockCosting::enabled($company) ? $this->opening->readiness($company) : null,
            'accounts' => DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', '!=', '1200')->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
            'openingAccount' => (int) (company_setting(StockOpening::OPENING_ACCOUNT, $company) ?: 0) ?: null,
        ]);
    }

    public function store()
    {
        $company = $this->authorizeCosting();
        ProvisionalFeatures::refuseSwitchOn(true);
        $this->opening->create($company);

        return back()->with('success', __('Opening valuation snapshot taken.'));
    }

    public function confirm(Request $request, int $snapshot)
    {
        $company = $this->authorizeCosting();
        $data = $request->validate(['lines' => 'required|array', 'lines.*.cost' => 'nullable|numeric|min:0', 'lines.*.basis' => 'nullable|string|max:120', 'lines.*.unknown' => 'nullable|boolean']);
        $this->opening->confirm($company, $snapshot, $data['lines']);

        return back()->with('success', __('Costs saved.'));
    }

    public function suggestions(int $snapshot)
    {
        $company = $this->authorizeCosting();
        $n = $this->opening->useSuggestions($company, $snapshot);

        return back()->with('success', __(':n line(s) took the suggested cost.', ['n' => $n]));
    }

    public function unknown(int $snapshot)
    {
        $company = $this->authorizeCosting();
        $n = $this->opening->markRestUnknown($company, $snapshot);

        return back()->with('success', __(':n line(s) marked Unknown.', ['n' => $n]));
    }

    public function approve(int $snapshot)
    {
        $company = $this->authorizeCosting();
        ProvisionalFeatures::refuseSwitchOn(true);
        $this->opening->approve($company, $snapshot);

        return back()->with('success', __('Opening valuation approved.'));
    }

    public function cancel(Request $request, int $snapshot)
    {
        $company = $this->authorizeCosting();
        $data = $request->validate(['cancel_reason' => 'required|string|max:500']);
        $this->opening->cancel($company, $snapshot, $data['cancel_reason']);

        return back()->with('success', __('Opening valuation cancelled.'));
    }

    public function account(Request $request)
    {
        $company = $this->authorizeCosting();
        $data = $request->validate(['account_id' => ['nullable', 'integer', Rule::exists('chart_of_accounts', 'id')->where('created_by', $company)->whereNot('account_code', '1200')]]);
        $old = (int) (company_setting(StockOpening::OPENING_ACCOUNT, $company) ?: 0);
        $new = (int) ($data['account_id'] ?? 0);
        setSetting(StockOpening::OPENING_ACCOUNT, $new ? (string) $new : '', $company);
        Cache::forget('company_settings_'.$company);
        if ($old !== $new) {
            app(\App\Services\Audit\AuditTrail::class)->summary('setting', $company, 0, 'Inventory costing', 'changed', [StockOpening::OPENING_ACCOUNT => $new ?: null]);
        }

        return back()->with('success', __('Opening difference account saved.'));
    }

    public function difference(Request $request, int $snapshot)
    {
        $company = $this->authorizeCosting();
        ProvisionalFeatures::refuseSwitchOn(true);
        $data = $request->validate(['journal_reason' => 'required|string|max:500']);
        $this->opening->postDifference($company, $snapshot, $data['journal_reason']);

        return back()->with('success', __('Opening difference posted.'));
    }

    private function authorizeCosting(): int
    {
        abort_unless(Auth::user()->can(StockCosting::PERMISSION), 403);

        return (int) creatorId();
    }
}
