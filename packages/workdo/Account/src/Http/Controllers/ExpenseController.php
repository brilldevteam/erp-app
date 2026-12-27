<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Events\ApproveExpense;
use Workdo\Account\Events\CreateExpense;
use Workdo\Account\Events\DestroyExpense;
use Workdo\Account\Events\PostExpense;
use Workdo\Account\Events\UpdateExpense;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\ExpenseCategories;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Http\Requests\StoreExpenseRequest;
use Workdo\Account\Http\Requests\UpdateExpenseRequest;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Services\JournalService;

class ExpenseController extends Controller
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
        if(Auth::user()->can('manage-expenses')){
            $query = Expense::with(['category:id,category_name', 'bankAccount:id,account_name', 'chartOfAccount:id,account_code,account_name', 'costCentre:id,code,name', 'approvedBy:id,name'])
                ->select('id', 'expense_number', 'expense_date', 'category_id', 'cost_centre_id', 'project_id', 'bank_account_id', 'chart_of_account_id', 'amount', 'currency_code', 'exchange_rate', 'base_amount', 'description', 'reference_number', 'status', 'approved_by', 'created_at')
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-expenses')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-expenses')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

            if ($request->search) {
                $search = trim($request->search);
                $query->where(function ($q) use ($search) {
                    $q->where('expense_number', 'like', "%{$search}%")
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
                $query->whereBetween('expense_date', [$request->date_from, $request->date_to]);
            }
            if ($request->bank_account_id) {
                $query->where('bank_account_id', $request->bank_account_id);
            }
            if ($request->chart_of_account_id) {
                $query->where('chart_of_account_id', $request->chart_of_account_id);
            }

            // Company-wide totals for the summary boxes (same visibility as the list, before filters).
            $scope = Expense::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-expenses')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-expenses')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $scope)->count(),
                'to_approve' => (clone $scope)->where('status', 'draft')->count(),
                'to_post' => (clone $scope)->where('status', 'approved')->count(),
                'spent_this_month' => round((float) (clone $scope)->where('status', 'posted')
                    ->whereBetween('expense_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->sum(\Illuminate\Support\Facades\DB::raw('COALESCE(base_amount, amount)')), 2),
            ];

            // Only known columns can be sorted on.
            $sort = in_array($request->sort, ['expense_number', 'expense_date', 'amount', 'status', 'created_at'], true) ? $request->sort : null;
            $direction = strtolower((string) $request->direction) === 'asc' ? 'asc' : 'desc';
            if ($sort) {
                $query->orderBy($sort, $direction)->orderBy('id', $direction);
            } else {
                $query->latest()->orderByDesc('id');
            }

            $expenses = $query->paginate($request->per_page ?? 10)->withQueryString();

            $categories = ExpenseCategories::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'category_name')
                ->get();

            $bankAccounts = BankAccount::where('created_by', creatorId())
                ->where('is_active', true)
                ->select('id', 'account_name')
                ->get();

            $chartOfAccounts = ChartOfAccount::where('created_by', creatorId())
                ->where('is_active', true)
                ->whereBetween('account_code', ['5000', '6999'])
                ->select('id', 'account_code', 'account_name')
                ->orderBy('account_code')
                ->get();

            return Inertia::render('Account/Expenses/Index', [
                'expenses' => $expenses,
                'categories' => $categories,
                'bankAccounts' => $bankAccounts,
                'chartOfAccounts' => $chartOfAccounts,
                'costCentres' => \Workdo\Account\Services\CostCentres::options(null, $expenses->getCollection()->pluck('cost_centre_id')->filter()->all()),
                'projects' => \Workdo\Account\Services\Projects::options($expenses->getCollection()->pluck('project_id')->filter()->all()),
                'summary' => $summary,
                'filters' => $request->only(['search', 'category_id', 'status', 'date_from', 'date_to', 'bank_account_id', 'chart_of_account_id'])
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreExpenseRequest $request)
    {
        if(Auth::user()->can('create-expenses')){
            $validated = $request->validated();
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues($validated, 'amount');

            $expense = new Expense();
            $expense->expense_date = $validated['expense_date'];
            $expense->category_id = $validated['category_id'];
            $expense->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null);
            // Shakir #51 (C1a 8d): an active project of this company, and only on an income or expense account.
            $expense->project_id = \Workdo\Account\Services\Projects::forEnteredLine((int) $validated['chart_of_account_id'],
                \Workdo\Account\Services\Projects::resolve($validated['project_id'] ?? null), 'project_id');
            $expense->bank_account_id = $validated['bank_account_id'];
            $expense->chart_of_account_id = $validated['chart_of_account_id'];
            $expense->amount = $validated['amount'];
            $expense->currency_code = $currency['currency_code'];
            $expense->exchange_rate = $currency['exchange_rate'];
            $expense->base_amount = $currency['base_amount'];
            $expense->description = $validated['description'];
            $expense->reference_number = $validated['reference_number'];
            $expense->status = 'draft';
            $expense->creator_id = Auth::id();
            $expense->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($expense)->save());

            CreateExpense::dispatch($request, $expense);

            return redirect()->route('account.expenses.index')->with('success', __('The expense has been created successfully.'));
        }
        else{
            return redirect()->route('account.expenses.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateExpenseRequest $request, Expense $expense)
    {
        if(Auth::user()->can('edit-expenses') && $expense->created_by == creatorId()){
            if ($expense->status != 'draft') {
                return redirect()->route('account.expenses.index')->with('error', __('Cannot update posted expense.'));
            }

            $validated = $request->validated();
            $currency = app(\Workdo\Account\Services\CurrencyConversionService::class)->transactionValues($validated, 'amount');

            $expense->expense_date = $validated['expense_date'];
            $expense->category_id = $validated['category_id'];
            $expense->cost_centre_id = \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null, $expense->cost_centre_id);
            // A closed project stays only on this same record.
            $expense->project_id = \Workdo\Account\Services\Projects::forEnteredLine((int) $validated['chart_of_account_id'],
                \Workdo\Account\Services\Projects::resolve($validated['project_id'] ?? null, array_filter([$expense->project_id])), 'project_id');
            $expense->bank_account_id = $validated['bank_account_id'];
            $expense->chart_of_account_id = $validated['chart_of_account_id'];
            $expense->amount = $validated['amount'];
            $expense->currency_code = $currency['currency_code'];
            $expense->exchange_rate = $currency['exchange_rate'];
            $expense->base_amount = $currency['base_amount'];
            $expense->description = $validated['description'];
            $expense->reference_number = $validated['reference_number'];
            if (app(AuditTrail::class)->record($expense, 'changed', fn () => $expense->save(), status: 'draft') === false) {
                return redirect()->route('account.expenses.index')->with('error', __('Cannot update posted expense.'));
            }

            UpdateExpense::dispatch($request, $expense);

            return back()->with('success', __('The expense details are updated successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Expense $expense)
    {
        if(Auth::user()->can('delete-expenses') && $expense->created_by == creatorId()){

            if ($expense->status != 'draft') {
                return back()->with('error', __('Cannot delete posted expense.'));
            }

            $deleted = app(AuditTrail::class)->record($expense, 'deleted', function () use ($expense) {
                DestroyExpense::dispatch($expense);

                return $expense->delete();
            }, status: 'draft');
            if ($deleted === false) {
                return back()->with('error', __('Cannot delete posted expense.'));
            }

            return back()->with('success', __('Expense deleted successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function approve(Expense $expense)
    {
        if(Auth::user()->can('approve-expenses') && $expense->created_by == creatorId()){

            // Only a draft: approving a posted one again would let it be posted, and paid from the bank, a second time.
            $approved = app(AuditTrail::class)->record($expense, 'approved', function () use ($expense) {
                ApproveExpense::dispatch($expense);

                return $expense->update([
                    'status' => 'approved',
                    'approved_by' => Auth::id(),
                ]);
            }, status: 'draft');
            if ($approved === false) {
                return back()->with('error', __('Only draft expenses can be approved.'));
            }

            return back()->with('success', __('Expense approved successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function post(Expense $expense)
    {
        if(Auth::user()->can('post-expenses') && $expense->created_by == creatorId()){
            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot post it twice.
                $posted = app(AuditTrail::class)->record($expense, 'posted', function () use ($expense) {
                    $locked = Expense::whereKey($expense->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status === 'posted') {
                        return false;
                    }

                    $this->journalService->createExpenseEntryJournal($locked);
                    $this->bankTransactionsService->createExpensePayment($locked);

                    $locked->update([
                        'status' => 'posted',
                    ]);

                    return true;
                }, attempts: 3);

                if (!$posted) {
                    return back()->with('error', __('This expense is already posted.'));
                }
                $expense->refresh();

                PostExpense::dispatch($expense);

                return back()->with('success', __('Expense posted successfully.'));
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
