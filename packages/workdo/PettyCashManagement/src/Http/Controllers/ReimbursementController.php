<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Http\Requests\StoreReimbursementRequest;
use Workdo\PettyCashManagement\Http\Requests\UpdateReimbursementRequest;
use Workdo\PettyCashManagement\Events\CreateReimbursement;
use Workdo\PettyCashManagement\Events\UpdateReimbursement;
use Workdo\PettyCashManagement\Events\UpdateStatusReimbursement;
use Workdo\PettyCashManagement\Events\DestroyReimbursement;
use Workdo\PettyCashManagement\Events\CreatePettyCashExpense;
use Illuminate\Routing\Controller;
use Workdo\PettyCashManagement\Services\PettyCashLedger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;
use App\Models\User;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;

class ReimbursementController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-reimbursements')){
            $reimbursements = PettyCashReimbursement::query()
                ->with(['user:id,name', 'category:id,name', 'approver:id,name'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-reimbursements')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-reimbursements')) {
                        $q->where(function($subQ) {
                            $subQ->where('creator_id', Auth::id())->orwhere('user_id', Auth::id());
                        });
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('reimbursement_number'), function($q) {
                    $search = trim(request('reimbursement_number'));
                    $q->where(function ($searchQuery) use ($search) {
                        $searchQuery->where('reimbursement_number', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('category', fn ($category) => $category->where('name', 'like', "%{$search}%"));
                    });
                })
                ->when(request('user_id') && request('user_id') !== '', fn($q) => $q->where('user_id', request('user_id')))
                ->when(request('category_id') && request('category_id') !== '', fn($q) => $q->where('category_id', request('category_id')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('approved_by') && request('approved_by') !== '', fn($q) => $q->where('approved_by', request('approved_by')))
                ->when(in_array(request('sort'), ['request_date', 'amount', 'approved_amount', 'status'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Filter users based on permissions
            if(Auth::user()->can('manage-any-reimbursements')) {
                $users = User::where('created_by', creatorId())->emp()->select('id', 'name')->get();
            } elseif(Auth::user()->can('manage-own-reimbursements')) {
                $users = User::where('id', Auth::id())->select('id', 'name')->get();
            } else {
                $users = collect();
            }

            $categories = PettyCashCategory::where('created_by', creatorId())->select('id', 'name')->get();

            return Inertia::render('PettyCashManagement/Reimbursements/Index', [
                'reimbursements' => $reimbursements,
                'users'          => $users,
                'categories'     => $categories
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreReimbursementRequest $request)
    {
        if(Auth::user()->can('create-reimbursements')){
            $validated = $request->validated();

            $reimbursement               = new PettyCashReimbursement();
            $reimbursement->user_id      = $validated['user_id'];
            $reimbursement->category_id  = $validated['category_id'];
            $reimbursement->amount       = $validated['amount'];
            $reimbursement->request_date = $validated['request_date'];
            $reimbursement->status       = 0;
            $reimbursement->description  = $validated['description'] ?? null;
            if ($request->hasFile('receipt_path')) {
                // Receipts are in public storage: a random name cannot be guessed and never replaces another receipt.
                $fileNameToStore = Str::uuid() . '.' . strtolower($request->file('receipt_path')->getClientOriginalExtension());

                $uplaod = upload_file($request,'receipt_path',$fileNameToStore,'petty_cach_reimbursement');
                if($uplaod['flag'] == 1)
                {
                    $reimbursement->receipt_path = $uplaod['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $uplaod['msg']);
                }
            }
            $reimbursement->creator_id   = Auth::id();
            $reimbursement->created_by   = creatorId();
            app(AuditTrail::class)->created(fn () => tap($reimbursement)->save());

            CreateReimbursement::dispatch($request, $reimbursement);

            return redirect()->route('petty-cash-management.reimbursements.index')->with('success', __('The reimbursement has been created successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.reimbursements.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateReimbursementRequest $request, PettyCashReimbursement $reimbursement)
    {
        if(Auth::user()->can('edit-reimbursements')){
            if (!$reimbursement->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // Saving puts it back to pending, so an approved one could be paid a second time.
            if ((int) $reimbursement->status !== 0) {
                return redirect()->back()->with('error', __('Only pending reimbursements can be edited.'));
            }
            $validated = $request->validated();

            $reimbursement->user_id      = $validated['user_id'];
            $reimbursement->category_id  = $validated['category_id'];
            $reimbursement->amount       = $validated['amount'];
            $reimbursement->request_date = $validated['request_date'];
            $reimbursement->status       = 0;
            $reimbursement->description  = $validated['description'] ?? null;
            if ($request->hasFile('receipt_path')) {
                // Receipts are in public storage: a random name cannot be guessed and never replaces another receipt.
                $fileNameToStore = Str::uuid() . '.' . strtolower($request->file('receipt_path')->getClientOriginalExtension());

                $uplaod = upload_file($request,'receipt_path',$fileNameToStore,'petty_cach_reimbursement');
                if($uplaod['flag'] == 1)
                {
                    $reimbursement->receipt_path = $uplaod['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $uplaod['msg']);
                }
            }
            if (app(AuditTrail::class)->record($reimbursement, 'changed', fn () => $reimbursement->save(), status: '0') === false) {
                return redirect()->back()->with('error', __('Only pending reimbursements can be edited.'));
            }

            UpdateReimbursement::dispatch($request, $reimbursement);

            return redirect()->back()->with('success', __('The reimbursement details are updated successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.reimbursements.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(PettyCashReimbursement $reimbursement)
    {
        if(Auth::user()->can('delete-reimbursements')){
            if (!$reimbursement->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // Only someone who may approve can undo spending that was approved.
            if ((int) $reimbursement->status === 1 && !Auth::user()->can('approve-reimbursements')) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            if ($message = PettyCashLedger::cannotReverseMessage(PettyCashExpense::where('reimbursement_id', $reimbursement->id)->get())) {
                return redirect()->back()->with('error', $message);
            }
            $deleted = app(AuditTrail::class)->record($reimbursement, 'deleted', function () use ($reimbursement) {
                DestroyReimbursement::dispatch($reimbursement);

                // Approved spending is undone: journal removed and the amount returned to the fund.
                PettyCashLedger::reverse(PettyCashExpense::with('pettyCash')->where('reimbursement_id', $reimbursement->id)->get());

                return $reimbursement->delete();
            }, status: (string) $reimbursement->status);
            if ($deleted === false) {
                return redirect()->back()->with('error', __('This reimbursement has already been decided.'));
            }

            return redirect()->back()->with('success', __('The reimbursement has been deleted.'));
        }
        else{
            return redirect()->route('petty-cash-management.reimbursements.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(PettyCashReimbursement $reimbursement)
    {
        if(Auth::user()->can('approve-reimbursements')){
            if (!$reimbursement->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            if ((int) $reimbursement->status !== 0) {
                return redirect()->back()->with('error', __('This reimbursement has already been decided.'));
            }

            // approved_by is never taken from the browser: the approver is the signed-in person.
            $validated = request()->validate([
                'status'           => 'required|in:1,2',
                'approved_date'    => 'nullable|date',
                'approved_amount'  => 'required_if:status,1|nullable|numeric|gt:0',
                'rejection_reason' => 'nullable|string|max:1000'
            ]);

            if ($validated['status'] == '1') {
                if ($message = PettyCashLedger::approvalProblem($reimbursement->user_id, (float) $reimbursement->amount, (float) $validated['approved_amount'])) {
                    return redirect()->back()->with('error', $message);
                }
                $pattyCash = PettyCashLedger::currentFund();
                if (!$pattyCash) {
                    return redirect()->back()->with('error', __('Petty cash not found!'));
                }
                if ($pattyCash->status != 1) {
                    return redirect()->back()->with('error', __('Please approve petty cash first before processing reimbursement.'));
                }
                if ($message = PettyCashLedger::missingAccountMessage($reimbursement->category)) {
                    return redirect()->back()->with('error', $message);
                }
                $closing_balance = $pattyCash->closing_balance - $validated['approved_amount'];
                if ($closing_balance < 0) {
                    return redirect()->back()->with('error', __('Insufficient petty cash balance! Available balance: :balance, Requested amount: :amount', [
                        'balance' => number_format($pattyCash->closing_balance, 2),
                        'amount'  => number_format($validated['approved_amount'], 2)
                    ]));
                }
            }

            try {
                // The fund, the expense and its journal are saved together or not at all.
                app(AuditTrail::class)->record($reimbursement, $validated['status'] == '1' ? 'approved' : 'rejected', function () use ($validated, $reimbursement) {
                    // Lock the reimbursement so a double click or retry cannot approve it twice.
                    $locked = PettyCashReimbursement::whereKey($reimbursement->id)->lockForUpdate()->first();
                    if (!$locked || (int) $locked->status !== 0) {
                        throw new \RuntimeException(__('This reimbursement has already been decided.'));
                    }

                    $reimbursement->status = $validated['status'];

                    if ($validated['status'] == '1') {
                        $current   = PettyCashLedger::currentFund();
                        $pattyCash = $current ? PettyCash::whereKey($current->id)->lockForUpdate()->first() : null;
                        if (!$pattyCash || (int) $pattyCash->status !== 1) {
                            throw new \RuntimeException(__('Please approve petty cash first before processing reimbursement.'));
                        }
                        if ($pattyCash->closing_balance - $validated['approved_amount'] < 0) {
                            throw new \RuntimeException(__('Insufficient petty cash balance! Available balance: :balance, Requested amount: :amount', [
                                'balance' => number_format($pattyCash->closing_balance, 2),
                                'amount'  => number_format($validated['approved_amount'], 2),
                            ]));
                        }

                        $reimbursement->approved_date    = $validated['approved_date'] ?? now();
                        $reimbursement->approved_by      = Auth::id();
                        $reimbursement->approved_amount  = $validated['approved_amount'];
                        $reimbursement->rejection_reason = null;
                        $reimbursement->save();

                        $pattyCash->closing_balance = $pattyCash->closing_balance - $validated['approved_amount'];
                        $pattyCash->total_expense  += $validated['approved_amount'];
                        app(AuditTrail::class)->record($pattyCash, 'spending_added', fn () => $pattyCash->save());

                        $expense                   = new PettyCashExpense();
                        $expense->reimbursement_id = $reimbursement->id;
                        $expense->pettycash_id     = $pattyCash->id;
                        $expense->type             = 'reimbursement';
                        $expense->amount           = $validated['approved_amount'];
                        $expense->remarks          = $reimbursement->description;
                        $expense->status           = 1;
                        $expense->approved_at      = now();
                        $expense->approved_by      = Auth::id();
                        $expense->creator_id       = Auth::id();
                        $expense->created_by       = creatorId();
                        app(AuditTrail::class)->created(fn () => tap($expense)->save());

                        CreatePettyCashExpense::dispatch($expense);
                    } else {
                        $reimbursement->approved_date    = null;
                        $reimbursement->approved_by      = null;
                        $reimbursement->approved_amount  = null;
                        $reimbursement->rejection_reason = $validated['rejection_reason'] ?? null;
                        $reimbursement->save();
                    }
                });
            } catch (\Throwable $exception) {
                report($exception);

                return redirect()->back()->with('error', !$exception instanceof \Illuminate\Database\QueryException ? $exception->getMessage() : __('The reimbursement could not be approved. Please try again.'));
            }

            UpdateStatusReimbursement::dispatch($reimbursement);

            $message = $validated['status'] == '1' ? __('The reimbursement has been approved.') : __('The reimbursement has been rejected.');
            return redirect()->back()->with('success', $message);
        }
        else{
            return redirect()->route('petty-cash-management.reimbursements.index')->with('error', __('Permission denied'));
        }
    }

    public function getCategoriesByUser($userId)
    {
        if(Auth::user()->can('manage-reimbursements')){
            $categories = PettyCashCategory::where('created_by', creatorId())
                ->select('id', 'name')
                ->get();

            return response()->json($categories);
        }
        else{
            return response()->json([], 403);
        }
    }
}
