<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Events\ApproveRevenue;
use Workdo\Account\Events\CreateRevenue;
use Workdo\Account\Events\DestroyRevenue;
use Workdo\Account\Events\PostRevenue;
use Workdo\Account\Events\UpdateRevenue;
use Workdo\Account\Models\Revenue;
use Workdo\Account\Models\RevenueCategories;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Http\Requests\StoreRevenueRequest;
use Workdo\Account\Http\Requests\UpdateRevenueRequest;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Services\JournalService;

class RevenueController extends Controller
{
    protected $journalService;
    protected $bankTransactionsService;

    public function __construct(JournalService $journalService, BankTransactionsService $bankTransactionsService)
    {
        $this->journalService = $journalService;
        $this->bankTransactionsService = $bankTransactionsService;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-revenues')){
            $query = Revenue::with(['category:id,category_name', 'bankAccount:id,account_name', 'chartOfAccount:id,account_code,account_name', 'costCentre:id,code,name', 'approvedBy:id,name'])
                ->select('id', 'revenue_number', 'revenue_date', 'category_id', 'cost_centre_id', 'project_id', 'bank_account_id', 'chart_of_account_id', 'amount', 'currency_code', 'exchange_rate', 'base_amount', 'description', 'reference_number', 'status', 'approved_by', 'created_at')
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-revenues')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-revenues')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

            // Apply filters
            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('revenue_number', 'like', "%{$search}%")
                        ->orWhere('reference_number', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($category) => $category->where('category_name', 'like', "%{$search}%"))
                        ->orWhereHas('bankAccount', fn ($account) => $account->where('account_name', 'like', "%{$search}%"));
                });
            }
            if ($request->category_id) {
                $query->where('category_id', $request->category_id);
            }
            if ($request->status) {
                $query->where('status', $request->status);
            }
            if ($request->date_from && $request->date_to) {
                $query->whereBetween('revenue_date', [$request->date_from, $request->date_to]);
            }
            if ($request->bank_account_id) {
                $query->where('bank_account_id', $request->bank_account_id);
            }
            if ($request->chart_of_account_id) {
                $query->where('chart_of_account_id', $request->chart_of_account_id);
            }

            // Company-wide totals for the summary boxes (same visibility as the list, before filters).
            $scope = Revenue::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-revenues')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-revenues')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $scope)->count(),
                'to_approve' => (clone $scope)->where('status', 'draft')->count(),
                'to_post' => (clone $scope)->where('status', 'approved')->count(),
                'received_this_month' => round((float) (clone $scope)->where('status', 'posted')
                    ->whereBetween('revenue_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(base_amount, amount)')), 2),
            ];

            // Only known columns can be sorted on.
            $sort = in_array($request->sort, ['revenue_number', 'revenue_date', 'amount', 'status', 'created_at'], true) ? $request->sort : null;
            $direction = strtolower((string) $request->direction) === 'asc' ? 'asc' : 'desc';
            if ($sort) {
                $query->orderBy($sort, $direction)->orderBy('id', $direction);
            } else {
                $query->latest()->orderByDesc('id');
            }

            $revenues = $query->paginate($request->per_page ?? 10)->withQueryString();

            $categories = RevenueCategories::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'category_name')
                ->get();

            $bankAccounts = BankAccount::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'account_name')
                ->get();

            $chartOfAccounts = ChartOfAccount::where('created_by', creatorId())
                ->where('is_active', true)
                ->whereBetween('account_code', ['4000', '4999'])
                ->select('id', 'account_code', 'account_name')
                ->orderBy('account_code')
                ->get();
            return Inertia::render('Account/Revenues/Index', [
                'revenues' => $revenues,
                'categories' => $categories,
                'bankAccounts' => $bankAccounts,
                'chartOfAccounts' => $chartOfAccounts,
                'costCentres' => \Workdo\Account\Services\CostCentres::options(null, $revenues->getCollection()->pluck('cost_centre_id')->filter()->all()),
                'projects' => \Workdo\Account\Services\Projects::options($revenues->getCollection()->pluck('project_id')->filter()->all()),
                'summary' => $summary,
                'filters' => $request->only(['search', 'category_id', 'status', 'date_from', 'date_to', 'bank_account_id', 'chart_of_account_id'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreRevenueRequest $request)
    {
        if(Auth::user()->can('create-revenues')){
            $validated = $request->validated();
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues($validated, 'amount');

            $revenue = new Revenue();
            $revenue->revenue_date = $validated['revenue_date'];
            $revenue->category_id = $validated['category_id'];
            $revenue->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null);
            // Shakir #51 (C1a 8d): an active project of this company, and only on an income or expense account.
            $revenue->project_id = \Workdo\Account\Services\Projects::forEnteredLine((int) $validated['chart_of_account_id'],
                \Workdo\Account\Services\Projects::resolve($validated['project_id'] ?? null), 'project_id');
            $revenue->bank_account_id = $validated['bank_account_id'];
            $revenue->chart_of_account_id = $validated['chart_of_account_id'] ?? null;
            $revenue->amount = $validated['amount'];
            $revenue->currency_code = $currency['currency_code'];
            $revenue->exchange_rate = $currency['exchange_rate'];
            $revenue->base_amount = $currency['base_amount'];
            $revenue->description = $validated['description'];
            $revenue->reference_number = $validated['reference_number'];
            $revenue->status = 'draft';
            $revenue->creator_id = Auth::id();
            $revenue->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($revenue)->save());

            CreateRevenue::dispatch($request, $revenue);

            return redirect()->route('account.revenues.index')->with('success', __('The revenue has been created successfully.'));
        }
        else{
            return redirect()->route('account.revenues.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateRevenueRequest $request, Revenue $revenue)
    {
        if(Auth::user()->can('edit-revenues') && $revenue->created_by == creatorId()){
            if ($revenue->status != 'draft') {
                return redirect()->route('account.revenues.index')->with('error', __('Cannot update posted revenue.'));
            }

            $validated = $request->validated();
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues($validated, 'amount');

            $revenue->revenue_date = $validated['revenue_date'];
            $revenue->category_id = $validated['category_id'];
            $revenue->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null, $revenue->cost_centre_id);
            // A closed project stays only on this same record.
            $revenue->project_id = \Workdo\Account\Services\Projects::forEnteredLine((int) $validated['chart_of_account_id'],
                \Workdo\Account\Services\Projects::resolve($validated['project_id'] ?? null, array_filter([$revenue->project_id])), 'project_id');
            $revenue->bank_account_id = $validated['bank_account_id'];
            $revenue->chart_of_account_id = $validated['chart_of_account_id'] ?? null;
            $revenue->amount = $validated['amount'];
            $revenue->currency_code = $currency['currency_code'];
            $revenue->exchange_rate = $currency['exchange_rate'];
            $revenue->base_amount = $currency['base_amount'];
            $revenue->description = $validated['description'];
            $revenue->reference_number = $validated['reference_number'];
            if (app(AuditTrail::class)->record($revenue, 'changed', fn () => $revenue->save(), status: 'draft') === false) {
                return redirect()->route('account.revenues.index')->with('error', __('Cannot update posted revenue.'));
            }

            UpdateRevenue::dispatch($request, $revenue);

            return back()->with('success', __('The revenue details are updated successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Revenue $revenue)
    {
        if(Auth::user()->can('delete-revenues') && $revenue->created_by == creatorId()){

            if ($revenue->status != 'draft') {
                return back()->with('error', __('Cannot delete posted revenue.'));
            }

            $deleted = app(AuditTrail::class)->record($revenue, 'deleted', function () use ($revenue) {
                DestroyRevenue::dispatch($revenue);

                return $revenue->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Cannot delete posted revenue.'));
            }

            return back()->with('success', __('The revenue has been deleted.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function approve(Revenue $revenue)
    {
        if(Auth::user()->can('approve-revenues') && $revenue->created_by == creatorId()){

            // Only a draft: approving a posted one again would let it be posted, and paid from the bank, a second time.
            $approved = app(AuditTrail::class)->record($revenue, 'approved', function () use ($revenue) {
                ApproveRevenue::dispatch($revenue);

                return $revenue->update([
                    'status' => 'approved',
                    'approved_by' => Auth::id(),
                ]);
            }, status: 'draft');
            if ($approved === false) {
                return back()->with('error', __('Only draft revenues can be approved.'));
            }

            return back()->with('success', __('Revenue approved successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function post(Revenue $revenue)
    {
        if(Auth::user()->can('post-revenues') && $revenue->created_by == creatorId()){
            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot post it twice.
                $posted = app(AuditTrail::class)->record($revenue, 'posted', function () use ($revenue) {
                    $locked = Revenue::whereKey($revenue->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status === 'posted') {
                        return false;
                    }

                    $this->journalService->createRevenueEntryJournal($locked);
                    $this->bankTransactionsService->createRevenuePayment($locked);

                    $locked->update([
                        'status' => 'posted',
                    ]);

                    return true;
                }, attempts: 3);

                if (!$posted) {
                    return back()->with('error', __('This revenue is already posted.'));
                }
                $revenue->refresh();

                PostRevenue::dispatch($revenue);

                return back()->with('success', __('Revenue posted successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
