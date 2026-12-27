<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Http\Requests\StoreBankTransferRequest;
use Workdo\Account\Http\Requests\UpdateBankTransferRequest;
use Workdo\Account\Events\CreateBankTransfer;
use Workdo\Account\Events\UpdateBankTransfer;
use Workdo\Account\Events\DestroyBankTransfer;
use Workdo\Account\Events\ProcessBankTransfer;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class BankTransferController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-bank-transfers')){
            // Same any/own scope for the list and the summary cards.
            $scope = fn () => BankTransfer::query()
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-bank-transfers')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-bank-transfers')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });
            $search = request('search', request('transfer_number'));
            $sortable = ['transfer_number', 'transfer_date', 'transfer_amount', 'status', 'created_at'];
            $sort = in_array(request('sort'), $sortable, true) ? request('sort') : null;
            $direction = request('direction') === 'asc' ? 'asc' : 'desc';

            $banktransfers = $scope()
                ->with(['fromAccount', 'toAccount'])
                ->when($search, function($q) use ($search) {
                    $q->where(function($query) use ($search) {
                        $query->where('transfer_number', 'like', '%' . $search . '%')
                              ->orWhere('reference_number', 'like', '%' . $search . '%')
                              ->orWhere('description', 'like', '%' . $search . '%');
                    });
                })
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('from_account_id'), fn($q) => $q->where('from_account_id', request('from_account_id')))
                ->when(request('to_account_id'), fn($q) => $q->where('to_account_id', request('to_account_id')))
                ->when(request('date_from'), fn($q) => $q->whereDate('transfer_date', '>=', request('date_from')))
                ->when(request('date_to'), fn($q) => $q->whereDate('transfer_date', '<=', request('date_to')))
                ->when($sort, fn($q) => $q->orderBy($sort, $direction)->orderBy('id', $direction), fn($q) => $q->latest()->latest('id'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $bankaccounts = BankAccount::where('is_active', true)->where('created_by', creatorId())->select('id', 'account_name', 'current_balance')->get();

            return Inertia::render('Account/BankTransfers/Index', [
                'banktransfers' => $banktransfers,
                'bankaccounts' => $bankaccounts,
                'summary' => [
                    'total' => $scope()->count(),
                    'pending' => $scope()->where('status', 'pending')->count(),
                    'completed_this_month' => (float) $scope()->where('status', 'completed')
                        ->whereBetween('transfer_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                        ->sum('transfer_amount'),
                    'failed' => $scope()->where('status', 'failed')->count(),
                ],
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreBankTransferRequest $request)
    {
        if(Auth::user()->can('create-bank-transfers')){
            $validated = $request->validated();

            // Validate sufficient balance
            $fromAccount = BankAccount::find($validated['from_account_id']);
            $totalAmount = $validated['transfer_amount'] + ($validated['transfer_charges'] ?? 0);

            if ($fromAccount->current_balance < $totalAmount) {
                return back()->with('error', __('Insufficient balance in source account'));
            }

            $banktransfer = new BankTransfer();
            $banktransfer->transfer_number = BankTransfer::generateTransferNumber();
            $banktransfer->transfer_date = $validated['transfer_date'];
            $banktransfer->from_account_id = $validated['from_account_id'];
            $banktransfer->to_account_id = $validated['to_account_id'];
            $banktransfer->transfer_amount = $validated['transfer_amount'];
            $banktransfer->transfer_charges = $validated['transfer_charges'] ?? 0;
            $banktransfer->reference_number = $validated['reference_number'];
            $banktransfer->description = $validated['description'];
            $banktransfer->status = 'pending';
            $banktransfer->creator_id = Auth::id();
            $banktransfer->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($banktransfer)->save());

            CreateBankTransfer::dispatch($request, $banktransfer);

            return redirect()->route('account.bank-transfers.index')->with('success', __('The bank transfer has been created successfully.'));
        }
        else{
            return redirect()->route('account.bank-transfers.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateBankTransferRequest $request, BankTransfer $banktransfer)
    {
        if(Auth::user()->can('edit-bank-transfers')){
            if($banktransfer->status !== 'pending') {
                return back()->with('error', __('Only pending transfers can be edited'));
            }

            $validated = $request->validated();

            // Validate sufficient balance
            $fromAccount = BankAccount::find($validated['from_account_id']);
            $totalAmount = $validated['transfer_amount'] + ($validated['transfer_charges'] ?? 0);

            if ($fromAccount->current_balance < $totalAmount) {
                return back()->with('error', __('Insufficient balance in source account'));
            }

            $banktransfer->transfer_date = $validated['transfer_date'];
            $banktransfer->from_account_id = $validated['from_account_id'];
            $banktransfer->to_account_id = $validated['to_account_id'];
            $banktransfer->transfer_amount = $validated['transfer_amount'];
            $banktransfer->transfer_charges = $validated['transfer_charges'] ?? 0;
            $banktransfer->reference_number = $validated['reference_number'];
            $banktransfer->description = $validated['description'];
            if (app(AuditTrail::class)->record($banktransfer, 'changed', fn () => $banktransfer->save(), status: 'pending') === false) {
                return back()->with('error', __('Only pending transfers can be edited'));
            }

            UpdateBankTransfer::dispatch($request, $banktransfer);

            return redirect()->back()->with('success', __('The bank transfer details are updated successfully.'));
        }
        else{
            return redirect()->route('account.bank-transfers.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(BankTransfer $banktransfer)
    {
        if(Auth::user()->can('delete-bank-transfers')){
            if($banktransfer->status !== 'pending') {
                return back()->with('error', __('Only pending transfers can be deleted'));
            }

            $deleted = app(AuditTrail::class)->record($banktransfer, 'deleted', function () use ($banktransfer) {
                DestroyBankTransfer::dispatch($banktransfer);

                return $banktransfer->delete();
            }, status: 'pending');
            if ($deleted === false) {
                return back()->with('error', __('Only pending transfers can be deleted'));
            }

            return redirect()->back()->with('success', __('The bank transfer has been deleted.'));
        }
        else{
            return redirect()->route('account.bank-transfers.index')->with('error', __('Permission denied'));
        }
    }

    public function process(BankTransfer $banktransfer)
    {
        if(Auth::user()->can('process-bank-transfers')){
            if($banktransfer->status !== 'pending') {
                return back()->with('error', __('Transfer is not in pending status'));
            }

            try {
                // Everything is saved or nothing is. Locked and re-checked, so a second click cannot process it twice.
                $processed = app(AuditTrail::class)->record($banktransfer, 'completed', function () use ($banktransfer) {
                    $locked = BankTransfer::whereKey($banktransfer->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status !== 'pending') {
                        return false;
                    }

                    // Create dual bank transactions
                    $bankTransactionsService = new BankTransactionsService();
                    $bankTransactionsService->createTransferBankTransactions($locked);

                    // Create journal entries
                    $journalService = new JournalService();
                    $journalEntry = $journalService->createBankTransferJournal($locked);

                    // Update bank account balances
                    $bankTransactionsService->updateBankBalance($locked->from_account_id, -$locked->total_debit);
                    $bankTransactionsService->updateBankBalance($locked->to_account_id, $locked->transfer_amount);

                    // Update status to completed
                    $locked->status = 'completed';
                    $locked->journal_entry_id = $journalEntry->id;
                    $locked->save();

                    return true;
                }, attempts: 3);

                if (!$processed) {
                    return back()->with('error', __('Transfer is not in pending status'));
                }
                $banktransfer->refresh();

                ProcessBankTransfer::dispatch($banktransfer);

                return back()->with('success', __('Bank transfer processed successfully'));
            } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
                // Nothing is wrong with the transfer: it stays pending, so its date can be changed.
                return back()->with('error', $e->getMessage());
            } catch (\Exception $e) {
                // Update status to failed, unless another request has already completed it
                app(AuditTrail::class)->record($banktransfer, 'failed', fn () => BankTransfer::whereKey($banktransfer->id)->where('status', 'pending')->update(['status' => 'failed']));

                return back()->with('error', __('Error processing transfer: ') . $e->getMessage());
            }
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}