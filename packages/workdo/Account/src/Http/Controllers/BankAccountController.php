<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Http\Requests\StoreBankAccountRequest;
use Workdo\Account\Http\Requests\UpdateBankAccountRequest;
use Workdo\Account\Events\CreateBankAccount;
use Workdo\Account\Events\UpdateBankAccount;
use Workdo\Account\Events\DestroyBankAccount;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;

class BankAccountController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-bank-accounts')){
            // Same any/own scope for the list and the summary cards.
            $scope = fn () => BankAccount::query()
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-bank-accounts')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-bank-accounts')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });
            // Older accounts store the type as a number (0-3), newer ones as text.
            $typeValues = [
                'checking' => ['0', 'checking'],
                'savings' => ['1', 'savings'],
                'credit' => ['2', 'credit'],
                'loan' => ['3', 'loan'],
                'cash' => ['cash'],
            ];
            $search = request('search', request('account_number'));
            $sortable = ['account_number', 'account_name', 'bank_name', 'current_balance', 'created_at'];
            $sort = in_array(request('sort'), $sortable, true) ? request('sort') : null;
            $direction = request('direction') === 'asc' ? 'asc' : 'desc';

            $bankaccounts = $scope()
                ->with(['gl_account'])
                ->when($search, function($q) use ($search) {
                    $q->where(function($query) use ($search) {
                    $query->where('account_number', 'like', '%' . $search . '%');
                    $query->orWhere('account_name', 'like', '%' . $search . '%');
                    $query->orWhere('bank_name', 'like', '%' . $search . '%');
                    });
                })
                ->when(request('bank_name'), fn($q) => $q->where('bank_name', 'like', '%' . request('bank_name') . '%'))
                ->when(request('account_type') !== null && request('account_type') !== '', fn($q) => $q->whereIn('account_type', $typeValues[request('account_type')] ?? [request('account_type')]))
                ->when(request('is_active') !== null && request('is_active') !== '', fn($q) => $q->where('is_active', request('is_active') === '1'))
                ->when($sort, fn($q) => $q->orderBy($sort, $direction)->orderBy('id', $direction), fn($q) => $q->latest()->latest('id'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('Account/BankAccounts/Index', [
                'bankaccounts' => $bankaccounts,
                'summary' => [
                    'total' => $scope()->count(),
                    'active' => $scope()->where('is_active', true)->count(),
                    'balance' => (float) $scope()->where('is_active', true)->sum('current_balance'),
                    'no_gl_link' => $scope()->where('is_active', true)->whereNull('gl_account_id')->count(),
                ],
                'chartofaccounts' => ChartOfAccount::where('created_by', creatorId())
                    ->where('is_active', true)
                    ->whereBetween('account_code', ['1000', '1099'])
                    ->select('id', 'account_code', 'account_name')
                    ->orderBy('account_code')
                    ->get(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreBankAccountRequest $request)
    {
        if(Auth::user()->can('create-bank-accounts')){
            $validated = $request->validated();
            $validated['is_active'] = $request->boolean('is_active', false);

            $bankaccount = new BankAccount();
            $bankaccount->account_number = $validated['account_number'];
            $bankaccount->account_name = $validated['account_name'];
            $bankaccount->bank_name = $validated['bank_name'];
            $bankaccount->branch_name = $validated['branch_name'];
            $bankaccount->account_type = $validated['account_type'];
            $bankaccount->currency_code = strtoupper($validated['currency_code']);
            $bankaccount->payment_gateway = $validated['payment_gateway'];
            $bankaccount->opening_balance = $validated['opening_balance'];
            $bankaccount->current_balance = $validated['current_balance'];
            $bankaccount->iban = $validated['iban'];
            $bankaccount->swift_code = $validated['swift_code'];
            $bankaccount->routing_number = $validated['routing_number'];
            $bankaccount->is_active = $validated['is_active'];
            $bankaccount->gl_account_id = $validated['gl_account_id'];
            $bankaccount->creator_id = Auth::id();
            $bankaccount->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($bankaccount)->save());

            CreateBankAccount::dispatch($request, $bankaccount);

            return redirect()->route('account.bank-accounts.index')->with('success', __('The bank account has been created successfully.'));
        }
        else{
            return redirect()->route('account.bank-accounts.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateBankAccountRequest $request, BankAccount $bankaccount)
    {
        if(Auth::user()->can('edit-bank-accounts')){
            $validated = $request->validated();
            $validated['is_active'] = $request->boolean('is_active', false);

            $bankaccount->account_number = $validated['account_number'];
            $bankaccount->account_name = $validated['account_name'];
            $bankaccount->bank_name = $validated['bank_name'];
            $bankaccount->branch_name = $validated['branch_name'];
            $bankaccount->account_type = $validated['account_type'];
            $bankaccount->currency_code = strtoupper($validated['currency_code']);
            $bankaccount->payment_gateway = $validated['payment_gateway'];
            $bankaccount->opening_balance = $validated['opening_balance'];
            $bankaccount->current_balance = $validated['current_balance'];
            $bankaccount->iban = $validated['iban'];
            $bankaccount->swift_code = $validated['swift_code'];
            $bankaccount->routing_number = $validated['routing_number'];
            $bankaccount->is_active = $validated['is_active'];
            $bankaccount->gl_account_id = $validated['gl_account_id'];
            app(AuditTrail::class)->record($bankaccount, 'changed', fn () => $bankaccount->save());

            UpdateBankAccount::dispatch($request, $bankaccount);

            return redirect()->back()->with('success', __('The bank account details are updated successfully.'));
        }
        else{
            return redirect()->route('account.bank-accounts.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(BankAccount $bankaccount)
    {
        if(Auth::user()->can('delete-bank-accounts')){
            $problem = app(\Workdo\Account\Services\DeletionGuard::class)
                ->delete($bankaccount, fn () => DestroyBankAccount::dispatch($bankaccount));
            if ($problem) {
                return redirect()->back()->with('error', $problem);
            }

            return redirect()->back()->with('success', __('The bank account has been deleted.'));
        }
        else{
            return redirect()->route('account.bank-accounts.index')->with('error', __('Permission denied'));
        }
    }

    public function bankAccounts()
    {
        $bankAccounts = BankAccount::where('created_by', creatorId())
            ->where('is_active', true)
            ->select('id', 'account_name', 'account_number')
            ->get();

        return response()->json($bankAccounts);
    }
}
