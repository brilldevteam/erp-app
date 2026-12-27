<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\Account\Services\CostCentres;
use Workdo\DoubleEntry\Models\GlBudget;
use Workdo\DoubleEntry\Models\GlBudgetLine;
use Workdo\DoubleEntry\Services\FinanceReports\ForecastActuals;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * Finance phase 2, Planning B1a (Shakir #47): GL budgets. A budget is a draft until a second person approves it;
 * only approved budgets appear in Budget vs Actual. Nothing here posts or changes the ledger.
 * B1b (Shakir #48): forecast versions. A forecast's months inside the closed accounting period hold the posted
 * actual and cannot be edited; an approved forecast is never moved back to draft, a new version is made instead.
 */
class GlBudgetController extends Controller
{
    public function index()
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $totals = DB::table('gl_budget_lines as l')->join('gl_budgets as b', 'b.id', '=', 'l.gl_budget_id')
            ->where('b.created_by', $company)->groupBy('l.gl_budget_id')->selectRaw('l.gl_budget_id, COUNT(*) as line_count')
            ->pluck('line_count', 'gl_budget_id');

        $budgets = GlBudget::where('created_by', $company)->with('approver:id,name', 'source:id,name')
            ->orderByDesc('fiscal_year_start')->orderByDesc('id')->get()
            ->map(fn ($budget) => [
                'id' => $budget->id,
                'name' => $budget->name,
                'kind' => $budget->kind,
                'source' => $budget->source?->name,
                'year' => $budget->fiscal_year_start->format('M Y').' - '.$budget->fiscal_year_start->copy()->addMonthsNoOverflow(11)->format('M Y'),
                'status' => $budget->status,
                'approved_by' => $budget->approver?->name,
                'lines' => (int) ($totals[$budget->id] ?? 0),
            ]);

        return Inertia::render('DoubleEntry/Budgets/Index', [
            'budgets' => $budgets,
            'legacy' => $this->legacyBudgets($company),
            'canApprove' => Auth::user()->can('approve-gl-budgets'),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'fiscal_year_start' => ['required', 'date_format:Y-m'],
            'copy_actuals' => ['nullable', 'boolean'],
        ]);
        $company = (int) creatorId();
        $budget = DB::transaction(function () use ($data, $company) {
            $budget = GlBudget::create([
                'created_by' => $company,
                'creator_id' => Auth::id(),
                'last_edited_by' => Auth::id(),
                'name' => $data['name'],
                'kind' => 'budget',
                'fiscal_year_start' => $data['fiscal_year_start'].'-01',
                'status' => 'draft',
            ]);
            if (!empty($data['copy_actuals'])) {
                $this->copyLastYearActuals($budget);
            }
            app(AuditTrail::class)->summary('gl_budget', $company, (int) $budget->id, $budget->name, 'created',
                ['name' => $budget->name, 'kind' => 'budget', 'fiscal_year_start' => $data['fiscal_year_start'], 'copied_actuals' => !empty($data['copy_actuals'])]);

            return $budget;
        });

        return redirect()->route('double-entry.budgets.edit', $budget)->with('success', __('Budget created as a draft.'));
    }

    public function edit(Request $request, GlBudget $budget)
    {
        $this->authorizeManage();
        $this->authorizeCompany($budget);
        $centre = $this->centreParam($request);
        $months = $budget->months();
        $ledger = app(LedgerHelper::class);
        $accounts = collect($ledger->accounts())->filter(fn ($account) => !$account['is_cash'])
            ->map(fn ($account) => ['id' => $account['id'], 'label' => $account['label'], 'group' => $ledger->incomeGroup($account) ?? 'other'])
            ->values();

        $lines = GlBudgetLine::where('gl_budget_id', $budget->id)
            ->when($centre === null, fn ($q) => $q->whereNull('cost_centre_id'), fn ($q) => $q->where('cost_centre_id', $centre))
            ->get(['account_id', 'month', 'amount'])
            ->groupBy('account_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($row) => [$row->month => (string) $row->amount]));

        $forecasts = app(ForecastActuals::class);

        return Inertia::render('DoubleEntry/Budgets/Edit', [
            'budget' => [
                'id' => $budget->id, 'name' => $budget->name, 'kind' => $budget->kind, 'status' => $budget->status,
                'fiscal_year_start' => $budget->fiscal_year_start->format('Y-m'), 'source' => $budget->source?->name,
            ],
            'closedMonths' => $budget->kind === 'forecast' ? $forecasts->closedMonths($budget) : [],
            'changedActuals' => $forecasts->changed($budget),
            'months' => $months,
            'accounts' => $accounts,
            'lines' => $lines,
            'costCentres' => CostCentres::options($centre),
            'costCentre' => $centre,
            'canApprove' => Auth::user()->can('approve-gl-budgets'),
            'baseCurrency' => strtoupper((string) (company_setting('defaultCurrency', creatorId()) ?: 'QAR')),
        ]);
    }

    /** Save the grid for one cost centre (or none). Only a draft can change. Empty cells remove the line. */
    public function saveLines(Request $request, GlBudget $budget)
    {
        $this->authorizeManage();
        $this->authorizeCompany($budget);
        if ($budget->status !== 'draft') {
            return back()->withErrors(['budget' => __('Only a draft budget can be changed. Move it back to draft first.')]);
        }
        $months = $budget->months();
        $ledger = app(LedgerHelper::class);
        $allowed = array_keys(array_filter($ledger->accounts(), fn ($account) => !$account['is_cash']));
        $data = $request->validate([
            'cost_centre_id' => ['nullable'],
            'rows' => ['present', 'array', 'max:2000'],
            'rows.*.account_id' => ['required', 'integer', Rule::in($allowed)],
            'rows.*.amounts' => ['present', 'array'],
            'rows.*.amounts.*' => ['nullable', 'numeric', 'min:-9999999999999.99', 'max:9999999999999.99', 'decimal:0,2'],
        ], ['rows.*.account_id.in' => __('Choose an account of this company.')]);
        $centre = ($data['cost_centre_id'] ?? null) === null || $data['cost_centre_id'] === '' ? null : CostCentres::resolve($data['cost_centre_id']);

        $changed = 0;
        $refused = null;
        DB::transaction(function () use ($budget, $data, $months, $centre, &$changed, &$refused) {
            $budget = GlBudget::whereKey($budget->id)->lockForUpdate()->first();
            if ($budget->status !== 'draft') {
                return;
            }
            // A forecast's closed months hold the posted actual: refused here, inside the transaction, not only in the grid.
            $closed = $budget->kind === 'forecast' ? app(ForecastActuals::class)->closedMonths($budget) : [];
            foreach ($data['rows'] as $row) {
                foreach (array_keys($row['amounts']) as $month) {
                    if (in_array($month, $closed, true)) {
                        $refused = __(':month is closed: a forecast holds the posted actual there and it cannot be changed.', ['month' => $month]);

                        return;
                    }
                }
            }
            foreach ($data['rows'] as $row) {
                foreach ($row['amounts'] as $month => $value) {
                    if (!in_array($month, $months, true)) {
                        continue;
                    }
                    $query = GlBudgetLine::where('gl_budget_id', $budget->id)->where('account_id', $row['account_id'])->where('month', $month)
                        ->when($centre === null, fn ($q) => $q->whereNull('cost_centre_id'), fn ($q) => $q->where('cost_centre_id', $centre));
                    $existing = $query->first();
                    $amount = $value === null || $value === '' ? null : round((float) $value, 2);
                    if ($amount === null || abs($amount) < 0.005) {
                        if ($existing) {
                            $existing->delete();
                            $changed++;
                        }
                    } elseif (!$existing) {
                        GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $row['account_id'], 'month' => $month, 'cost_centre_id' => $centre, 'amount' => $amount]);
                        $changed++;
                    } elseif (abs((float) $existing->amount - $amount) >= 0.005) {
                        $existing->update(['amount' => $amount]);
                        $changed++;
                    }
                }
            }
            if ($closed) {
                // Closed months are refreshed from the ledger on every save of a draft forecast.
                app(ForecastActuals::class)->fill($budget, $closed);
            }
            if ($changed) {
                $budget->update(['last_edited_by' => Auth::id()]);
                app(AuditTrail::class)->summary('gl_budget', (int) $budget->created_by, (int) $budget->id, $budget->name, 'changed',
                    ['lines_changed' => $changed, 'cost_centre_id' => $centre, 'kind' => $budget->kind]);
            }
        });
        if ($refused) {
            return back()->withErrors(['budget' => $refused]);
        }

        return back()->with('success', $changed ? __('Budget saved.') : __('Nothing changed.'));
    }

    /** Approve a draft. The person who created or last changed it cannot approve it (maker-checker). */
    public function approve(GlBudget $budget)
    {
        abort_unless(Auth::user()->can('approve-gl-budgets'), 403);
        $this->authorizeCompany($budget);
        $error = null;
        DB::transaction(function () use ($budget, &$error) {
            $budget = GlBudget::whereKey($budget->id)->lockForUpdate()->first();
            if ($budget->status !== 'draft') {
                $error = __('Only a draft budget can be approved.');

                return;
            }
            if (in_array((int) Auth::id(), [(int) $budget->creator_id, (int) $budget->last_edited_by], true)) {
                $error = __('The person who created or changed a budget cannot approve it.');

                return;
            }
            if ($budget->kind === 'forecast') {
                // The closed months are taken from the ledger one last time; after approval they never change.
                app(ForecastActuals::class)->fill($budget);
            }
            if (!GlBudgetLine::where('gl_budget_id', $budget->id)->exists()) {
                $error = __('Add at least one budget amount before approving.');

                return;
            }
            $budget->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);
            app(AuditTrail::class)->summary('gl_budget', (int) $budget->created_by, (int) $budget->id, $budget->name, 'approved', ['status' => 'approved', 'kind' => $budget->kind]);
        });

        return $error ? back()->withErrors(['budget' => $error]) : back()->with('success', __('Budget approved.'));
    }

    /** Move an approved or archived budget back to draft, or archive it. */
    public function status(Request $request, GlBudget $budget)
    {
        $this->authorizeManage();
        $this->authorizeCompany($budget);
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'archived'])]]);
        if ($budget->status === $data['status']) {
            return back();
        }
        if ($data['status'] === 'draft' && $budget->kind === 'forecast' && $budget->approved_at !== null) {
            return back()->withErrors(['budget' => __('An approved forecast is kept as it is. Make a new forecast version to change it.')]);
        }
        if ($data['status'] === 'archived' && $budget->status === 'draft' && !GlBudgetLine::where('gl_budget_id', $budget->id)->exists()) {
            return back()->withErrors(['budget' => __('Delete an empty draft instead of archiving it.')]);
        }
        $old = $budget->status;
        $budget->update($data['status'] === 'draft'
            ? ['status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'last_edited_by' => Auth::id()]
            : ['status' => 'archived']);
        app(AuditTrail::class)->summary('gl_budget', (int) $budget->created_by, (int) $budget->id, $budget->name, 'changed', ['status' => $data['status'], 'previous_status' => $old]);

        return back()->with('success', $data['status'] === 'draft' ? __('Budget moved back to draft.') : __('Budget archived.'));
    }

    /**
     * A new draft forecast from an approved budget or forecast: open months copy the source, closed months take the
     * posted actual. The source is not changed.
     */
    public function makeForecast(Request $request, GlBudget $budget)
    {
        $this->authorizeManage();
        $this->authorizeCompany($budget);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        if ($budget->status !== 'approved') {
            return back()->withErrors(['budget' => __('A forecast can only be made from an approved budget or forecast.')]);
        }
        $forecast = DB::transaction(function () use ($budget, $data) {
            $forecast = GlBudget::create([
                'created_by' => $budget->created_by,
                'creator_id' => Auth::id(),
                'last_edited_by' => Auth::id(),
                'name' => $data['name'],
                'kind' => 'forecast',
                'source_budget_id' => $budget->id,
                'fiscal_year_start' => $budget->fiscal_year_start->toDateString(),
                'status' => 'draft',
            ]);
            $forecasts = app(ForecastActuals::class);
            $closed = $forecasts->closedMonths($forecast);
            GlBudgetLine::where('gl_budget_id', $budget->id)->whereNotIn('month', $closed)
                ->get(['account_id', 'month', 'cost_centre_id', 'amount'])
                ->each(fn ($line) => GlBudgetLine::create(['gl_budget_id' => $forecast->id, 'account_id' => $line->account_id, 'month' => $line->month,
                    'cost_centre_id' => $line->cost_centre_id, 'amount' => $line->amount]));
            // Balance-sheet accounts the source budgets in closed months also get their actual there.
            $sourceClosed = GlBudgetLine::where('gl_budget_id', $budget->id)->whereIn('month', $closed)->distinct()->pluck('account_id')->map(fn ($id) => (int) $id)->all();
            $actualLines = $forecasts->fill($forecast, $closed, $sourceClosed);
            app(AuditTrail::class)->summary('gl_budget', (int) $forecast->created_by, (int) $forecast->id, $forecast->name, 'created',
                ['name' => $forecast->name, 'kind' => 'forecast', 'source_budget_id' => $budget->id, 'source' => $budget->name,
                    'closed_months' => count($closed), 'actual_lines' => $actualLines]);

            return $forecast;
        });

        return redirect()->route('double-entry.budgets.edit', $forecast)->with('success', __('Forecast created as a draft.'));
    }

    public function destroy(GlBudget $budget)
    {
        $this->authorizeManage();
        $this->authorizeCompany($budget);
        if ($budget->status !== 'draft') {
            return back()->withErrors(['budget' => __('Only a draft budget can be deleted. Archive an approved budget instead.')]);
        }
        DB::transaction(function () use ($budget) {
            app(AuditTrail::class)->summary('gl_budget', (int) $budget->created_by, (int) $budget->id, $budget->name, 'deleted', ['name' => $budget->name]);
            $budget->delete();
        });

        return redirect()->route('double-entry.budgets.index')->with('success', __('Budget deleted.'));
    }

    /**
     * One-way copy of an older Budget Planner budget into a new draft GL budget. Each allocation is spread evenly
     * over the months of its period inside the new budget year; the last month takes the rounding. The original
     * Budget Planner records are not changed.
     */
    public function copyLegacy(Request $request)
    {
        $this->authorizeManage();
        $company = (int) creatorId();
        $data = $request->validate(['legacy_budget_id' => ['required', 'integer']]);
        abort_unless(DB::getSchemaBuilder()->hasTable('budgets'), 404);
        $legacy = DB::table('budgets as b')->join('budget_periods as p', 'p.id', '=', 'b.period_id')
            ->where('b.created_by', $company)->where('b.id', $data['legacy_budget_id'])
            ->first(['b.id', 'b.budget_name', 'p.start_date', 'p.end_date']);
        abort_unless($legacy, 404);
        $allocations = DB::table('budget_allocations as a')->join('chart_of_accounts as c', 'c.id', '=', 'a.account_id')
            ->where('a.budget_id', $legacy->id)->where('c.created_by', $company)
            ->get(['a.account_id', 'a.allocated_amount']);

        $start = Carbon::parse($legacy->start_date)->startOfMonth();
        $end = Carbon::parse($legacy->end_date)->startOfMonth();
        $budget = DB::transaction(function () use ($legacy, $allocations, $start, $end, $company) {
            $budget = GlBudget::create([
                'created_by' => $company, 'creator_id' => Auth::id(), 'last_edited_by' => Auth::id(),
                'name' => mb_substr($legacy->budget_name.' ('.__('copied from Budget Planner').')', 0, 120),
                'kind' => 'budget', 'fiscal_year_start' => $start->toDateString(), 'status' => 'draft',
            ]);
            $months = array_values(array_filter($budget->months(), fn ($month) => $month <= $end->format('Y-m')));
            foreach ($allocations as $allocation) {
                $this->spread($budget, (int) $allocation->account_id, (float) $allocation->allocated_amount, $months);
            }
            app(AuditTrail::class)->summary('gl_budget', $company, (int) $budget->id, $budget->name, 'created',
                ['copied_from_budget_planner' => (int) $legacy->id, 'allocations' => $allocations->count()]);

            return $budget;
        });

        return redirect()->route('double-entry.budgets.edit', $budget)->with('success', __('Budget Planner budget copied into a new draft.'));
    }

    private function spread(GlBudget $budget, int $accountId, float $total, array $months): void
    {
        if (!$months || abs($total) < 0.005) {
            return;
        }
        $each = floor(abs($total) / count($months) * 100) / 100 * ($total < 0 ? -1 : 1);
        foreach ($months as $i => $month) {
            $amount = $i === count($months) - 1 ? round($total - $each * (count($months) - 1), 2) : $each;
            if (abs($amount) >= 0.005) {
                GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => $accountId, 'month' => $month, 'amount' => $amount]);
            }
        }
    }

    /** Fill a new draft with last year's posted actuals per income and expense account, month by month (natural sign). */
    private function copyLastYearActuals(GlBudget $budget): void
    {
        $ledger = app(LedgerHelper::class);
        $accounts = array_filter($ledger->accounts(), fn ($account) => $ledger->incomeGroup($account) !== null);
        if (!$accounts) {
            return;
        }
        $from = $budget->fiscal_year_start->copy()->subYear()->startOfMonth();
        $to = $from->copy()->addMonthsNoOverflow(11)->endOfMonth();
        $rows = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('i.account_id', array_keys($accounts))
            ->groupBy('i.account_id', DB::raw("DATE_FORMAT(j.journal_date, '%Y-%m')"))
            ->selectRaw("i.account_id, DATE_FORMAT(j.journal_date, '%Y-%m') as month, SUM(i.debit_amount) - SUM(i.credit_amount) as amount")
            ->get();
        foreach ($rows as $row) {
            $sign = $accounts[(int) $row->account_id]['category'] === 'revenue' ? -1 : 1;
            $amount = round($sign * (float) $row->amount, 2);
            if (abs($amount) < 0.005) {
                continue;
            }
            $month = Carbon::createFromFormat('Y-m-d', $row->month.'-01')->addYear()->format('Y-m');
            GlBudgetLine::create(['gl_budget_id' => $budget->id, 'account_id' => (int) $row->account_id, 'month' => $month, 'amount' => $amount]);
        }
    }

    private function legacyBudgets(int $company): array
    {
        if (!DB::getSchemaBuilder()->hasTable('budgets') || !DB::getSchemaBuilder()->hasTable('budget_periods')) {
            return [];
        }

        return DB::table('budgets as b')->join('budget_periods as p', 'p.id', '=', 'b.period_id')
            ->where('b.created_by', $company)->orderByDesc('p.start_date')
            ->get(['b.id', 'b.budget_name', 'p.period_name', 'p.start_date', 'p.end_date', 'b.total_budget_amount'])
            ->map(fn ($row) => ['id' => $row->id, 'label' => $row->budget_name.' - '.$row->period_name.' ('.$row->start_date.' to '.$row->end_date.')'])
            ->all();
    }

    private function centreParam(Request $request): ?int
    {
        $value = (string) $request->query('cost_centre', '');

        return $value === '' ? null : CostCentres::resolve($value);
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::user()->can('manage-gl-budgets'), 403);
    }

    private function authorizeCompany(GlBudget $budget): void
    {
        abort_unless((int) $budget->created_by === (int) creatorId(), 404);
    }
}
