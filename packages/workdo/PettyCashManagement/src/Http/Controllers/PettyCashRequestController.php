<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Http\Requests\StorePettyCashRequestRequest;
use Workdo\PettyCashManagement\Http\Requests\UpdatePettyCashRequestRequest;
use Workdo\PettyCashManagement\Events\CreatePettyCashRequest;
use Workdo\PettyCashManagement\Events\UpdatePettyCashRequest;
use Workdo\PettyCashManagement\Events\UpdateStatusPettyCashRequest;
use Workdo\PettyCashManagement\Events\DestroyPettyCashRequest;
use Workdo\PettyCashManagement\Events\CreatePettyCashExpense;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use App\Models\User;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Services\PettyCashLedger;
use Workdo\PettyCashManagement\Services\PettyCashAttachmentService;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;

class PettyCashRequestController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-petty-cash-requests')){
            $pettycashrequests = PettyCashRequest::query()
                ->with(['user:id,name', 'category:id,name', 'approver:id,name', 'attachments.uploader:id,name'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-petty-cash-requests')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-petty-cash-requests')) {
                        $q->where(function($subQ) {
                            $subQ->where('creator_id', Auth::id())->orwhere('user_id', Auth::id());
                        });
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('request_number'), function($q) {
                    $search = trim(request('request_number'));
                    $q->where(function ($searchQuery) use ($search) {
                        $searchQuery->where('request_number', 'like', "%{$search}%")
                            ->orWhere('remarks', 'like', "%{$search}%")
                            ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('category', fn ($category) => $category->where('name', 'like', "%{$search}%"));
                    });
                })
                ->when(request('user_id') && request('user_id') !== '', fn($q) => $q->where('user_id', request('user_id')))
                ->when(request('categorie_id') && request('categorie_id') !== '', fn($q) => $q->where('categorie_id', request('categorie_id')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(in_array(request('sort'), ['request_date', 'requested_amount', 'approved_amount', 'status'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Filter users based on permissions
            if(Auth::user()->can('manage-any-petty-cash-requests')) {
                $users = User::where('created_by', creatorId())->emp()->select('id', 'name')->get();
            } elseif(Auth::user()->can('manage-own-petty-cash-requests')) {
                $users = User::where('id', Auth::id())->select('id', 'name')->get();
            } else {
                $users = collect();
            }

            $categories = PettyCashCategory::where('created_by', creatorId())->select('id', 'name')->get();

            return Inertia::render('PettyCashManagement/PettyCashRequests/Index', [
                'pettycashrequests'   => $pettycashrequests,
                'users'               => $users,
                'pettycashcategories' => $categories,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePettyCashRequestRequest $request)
    {
        if(Auth::user()->can('create-petty-cash-requests')){
            $validated = $request->validated();

            $pettycashrequest = new PettyCashRequest();
            $paths = [];
            try {
                // The request and its supporting documents are saved together or not at all.
                app(AuditTrail::class)->created(function () use ($validated, $request, $pettycashrequest, &$paths) {
                    $pettycashrequest->user_id          = $validated['user_id'];
                    $pettycashrequest->categorie_id     = $validated['categorie_id'];
                    $pettycashrequest->requested_amount = $validated['requested_amount'];
                    $pettycashrequest->request_date     = $validated['request_date'];
                    $pettycashrequest->status           = 0;
                    $pettycashrequest->remarks          = $validated['remarks'] ?? null;
                    $pettycashrequest->creator_id       = Auth::id();
                    $pettycashrequest->created_by       = creatorId();
                    $pettycashrequest->save();

                    app(PettyCashAttachmentService::class)->store(PettyCashAttachment::REQUEST, $pettycashrequest, $request->file('attachments', []), $paths);

                    return $pettycashrequest;
                });
            } catch (\Throwable $e) {
                app(PettyCashAttachmentService::class)->cleanup($paths);
                throw $e;
            }

            CreatePettyCashRequest::dispatch($request, $pettycashrequest);

            return redirect()->route('petty-cash-management.petty-cash-requests.index')->with('success', __('The petty cash request has been created successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-requests.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePettyCashRequestRequest $request, PettyCashRequest $pettycashrequest)
    {
        if(Auth::user()->can('edit-petty-cash-requests')){
            if (!$pettycashrequest->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            if ($pettycashrequest->is_bulk) {
                return redirect()->route('petty-cash-management.petty-cash-requests.bulk.show', $pettycashrequest->id);
            }
            // Saving would put an approved or rejected request back to pending; approved spending stays posted.
            if ((string) $pettycashrequest->status !== '0') {
                return redirect()->back()->with('error', __('Only pending petty cash requests can be edited.'));
            }

            $validated = $request->validated();

            $pettycashrequest->user_id          = $validated['user_id'];
            $pettycashrequest->categorie_id     = $validated['categorie_id'];
            $pettycashrequest->requested_amount = $validated['requested_amount'];
            $pettycashrequest->request_date     = $validated['request_date'];
            $pettycashrequest->status           = '0';
            $pettycashrequest->remarks          = $validated['remarks'] ?? null;
            if (app(AuditTrail::class)->record($pettycashrequest, 'changed', fn () => $pettycashrequest->save(), status: '0') === false) {
                return redirect()->back()->with('error', __('Only pending petty cash requests can be edited.'));
            }

            UpdatePettyCashRequest::dispatch($request, $pettycashrequest);

            return redirect()->back()->with('success', __('The petty cash request details are updated successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-requests.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(PettyCashRequest $pettycashrequest)
    {
        if(Auth::user()->can('approve-petty-cash-requests')){
            if (!$pettycashrequest->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // Bulk requests are decided on their own page, where every line is posted.
            if ($pettycashrequest->is_bulk) {
                return redirect()->route('petty-cash-management.petty-cash-requests.bulk.show', $pettycashrequest->id);
            }
            if ((int) $pettycashrequest->status !== 0) {
                return redirect()->back()->with('error', __('This petty cash request has already been decided.'));
            }

            // approved_by is never taken from the browser: the approver is the signed-in person.
            $validated = request()->validate([
                'status'           => 'required|in:1,2',
                'approved_at'      => 'nullable|date',
                'approved_amount'  => 'required_if:status,1|nullable|numeric|gt:0',
                'rejection_reason' => 'nullable|string|max:1000'
            ]);

            if ($validated['status'] == '1') {
                if ($message = PettyCashLedger::approvalProblem($pettycashrequest->user_id, (float) $pettycashrequest->requested_amount, (float) $validated['approved_amount'])) {
                    return redirect()->back()->with('error', $message);
                }
                $pattyCash = PettyCashLedger::currentFund();
                if (!$pattyCash) {
                    return redirect()->back()->with('error', __('No petty cash record found!'));
                }
                if ($pattyCash->status != 1) {
                    return redirect()->back()->with('error', __('Please approve petty cash first before processing request.'));
                }
                if ($message = PettyCashLedger::missingAccountMessage($pettycashrequest->category)) {
                    return redirect()->back()->with('error', $message);
                }
                $closing_balance = $pattyCash->closing_balance - $validated['approved_amount'];
                if ($closing_balance < 0) {
                    return redirect()->back()->with('error', __('Insufficient petty cash balance! Available balance: :balance, Requested amount: :amount', [
                        'balance' => number_format($pattyCash->closing_balance, 2),
                        'amount' => number_format($validated['approved_amount'], 2)
                    ]));
                }
            }

            try {
                // The fund, the expense and its journal are saved together or not at all.
                app(AuditTrail::class)->record($pettycashrequest, $validated['status'] == '1' ? 'approved' : 'rejected', function () use ($validated, $pettycashrequest) {
                    // Lock the request so a double click or retry cannot approve it twice.
                    $locked = PettyCashRequest::whereKey($pettycashrequest->id)->lockForUpdate()->first();
                    if (!$locked || (int) $locked->status !== 0) {
                        throw new \RuntimeException(__('This petty cash request has already been decided.'));
                    }

                    $pettycashrequest->status = $validated['status'];

                    if ($validated['status'] == '1') {
                        $current   = PettyCashLedger::currentFund();
                        $pattyCash = $current ? PettyCash::whereKey($current->id)->lockForUpdate()->first() : null;
                        if (!$pattyCash || (int) $pattyCash->status !== 1) {
                            throw new \RuntimeException(__('Please approve petty cash first before processing request.'));
                        }
                        if ($pattyCash->closing_balance - $validated['approved_amount'] < 0) {
                            throw new \RuntimeException(__('Insufficient petty cash balance! Available balance: :balance, Requested amount: :amount', [
                                'balance' => number_format($pattyCash->closing_balance, 2),
                                'amount'  => number_format($validated['approved_amount'], 2),
                            ]));
                        }

                        $pettycashrequest->approved_at      = $validated['approved_at'] ?? now();
                        $pettycashrequest->approved_by      = Auth::id();
                        $pettycashrequest->approved_amount  = $validated['approved_amount'];
                        $pettycashrequest->rejection_reason = null;
                        $pettycashrequest->save();

                        $pattyCash->closing_balance = $pattyCash->closing_balance - $validated['approved_amount'];
                        $pattyCash->total_expense  += $validated['approved_amount'];
                        app(AuditTrail::class)->record($pattyCash, 'spending_added', fn () => $pattyCash->save());

                        $expense               = new PettyCashExpense();
                        $expense->request_id   = $pettycashrequest->id;
                        $expense->pettycash_id = $pattyCash->id;
                        $expense->type         = 'pettycash';
                        $expense->amount       = $validated['approved_amount'];
                        $expense->remarks      = $pettycashrequest->remarks;
                        $expense->status       = 1;
                        $expense->approved_at  = now();
                        $expense->approved_by  = Auth::id();
                        $expense->creator_id   = Auth::id();
                        $expense->created_by   = creatorId();
                        app(AuditTrail::class)->created(fn () => tap($expense)->save());

                        CreatePettyCashExpense::dispatch($expense);
                    } else {
                        // Rejection
                        $pettycashrequest->approved_at      = null;
                        $pettycashrequest->approved_by      = null;
                        $pettycashrequest->approved_amount  = null;
                        $pettycashrequest->rejection_reason = $validated['rejection_reason'] ?? null;
                        $pettycashrequest->save();
                    }
                });
            } catch (\Throwable $exception) {
                report($exception);

                return redirect()->back()->with('error', !$exception instanceof \Illuminate\Database\QueryException ? $exception->getMessage() : __('The petty cash request could not be approved. Please try again.'));
            }

            UpdateStatusPettyCashRequest::dispatch($pettycashrequest);

            $message = $validated['status'] == '1' ? __('The petty cash request has been approved.') : __('The petty cash request has been rejected.');
            return redirect()->back()->with('success', $message);
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-requests.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(PettyCashRequest $pettycashrequest)
    {
        if(Auth::user()->can('delete-petty-cash-requests')){
            if (!$pettycashrequest->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // Only someone who may approve can undo spending that was approved.
            if ((int) $pettycashrequest->status === 1 && !Auth::user()->can('approve-petty-cash-requests')) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            $lineIds = [];
            $refusal = app(AuditTrail::class)->record($pettycashrequest, 'deleted', function () use ($pettycashrequest, &$lineIds) {
                // Lock the request and check everything again: it may have been approved or deleted since the checks above.
                $locked = PettyCashRequest::where('created_by', creatorId())->whereKey($pettycashrequest->id)->lockForUpdate()->first();
                if (!$locked) {
                    return __('This petty cash request no longer exists.');
                }
                if (!$locked->isOpenTo(Auth::user())
                    || ((int) $locked->status === 1 && !Auth::user()->can('approve-petty-cash-requests'))) {
                    return __('Permission denied');
                }

                $expenses = PettyCashExpense::where('request_id', $locked->id)->lockForUpdate()->get();
                if ($message = PettyCashLedger::cannotReverseMessage($expenses)) {
                    return $message;
                }

                $lineIds = \Workdo\PettyCashManagement\Models\PettyCashRequestLine::where('request_id', $locked->id)->pluck('id')->all();
                DestroyPettyCashRequest::dispatch($locked);

                // Approved spending is undone: journal removed and the amount returned to the fund.
                PettyCashLedger::reverse($expenses);

                // A bulk request also takes its lines with it, in the same transaction.
                \Workdo\PettyCashManagement\Models\PettyCashRequestLine::where('request_id', $locked->id)->delete();

                $locked->delete();

                return null;
            });
            if ($refusal) {
                return redirect()->back()->with('error', $refusal);
            }

            app(PettyCashAttachmentService::class)->removeAll(PettyCashAttachment::REQUEST, $pettycashrequest);
            $lineAttachments = $lineIds ? PettyCashAttachment::where('attachable_type', PettyCashAttachment::LINE)->whereIn('attachable_id', $lineIds)->get() : collect();
            foreach ($lineAttachments as $attachment) {
                $attachment->update(['removed_by' => Auth::id()]);
                $attachment->delete();
            }
            app(PettyCashAttachmentService::class)->cleanup($lineAttachments->pluck('file_path')->all());

            return redirect()->back()->with('success', __('The petty cash request has been deleted.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-requests.index')->with('error', __('Permission denied'));
        }
    }

    public function getCategoriesByUser($userId)
    {
        if(Auth::user()->can('manage-petty-cash-requests')){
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
