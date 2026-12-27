<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Http\Requests\StorePettyCashRequest;
use Workdo\PettyCashManagement\Http\Requests\UpdatePettyCashRequest;
use Workdo\PettyCashManagement\Events\CreatePettyCash;
use Workdo\PettyCashManagement\Events\UpdatePettyCash;
use Workdo\PettyCashManagement\Events\DestroyPettyCash;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\PettyCashManagement\Events\ApprovePettyCash;
use Workdo\PettyCashManagement\Models\PettyCashAttachment;
use Workdo\PettyCashManagement\Services\PettyCashAttachmentService;

class PettyCashController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-petty-cashes')){
            $pettycashes = PettyCash::query()
                ->with(['expenses.request.user:id,name', 'expenses.request.category:id,name', 'expenses.reimbursement.user:id,name', 'expenses.reimbursement.category:id,name', 'expenses.approver:id,name', 'attachments.uploader:id,name'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-petty-cashes')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-petty-cashes')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('pettycash_number'), function($q) {
                    $search = trim(request('pettycash_number'));
                    $q->where(function ($searchQuery) use ($search) {
                        $searchQuery->where('pettycash_number', 'like', "%{$search}%")
                            ->orWhere('remarks', 'like', "%{$search}%");
                    });
                })
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))

                // Newest by date first; imported records share one created_at, so that order was arbitrary.
                ->when(in_array(request('sort'), ['date', 'added_amount', 'closing_balance'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->orderByDesc('date')->orderByDesc('id'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $latestEntryId = \Workdo\PettyCashManagement\Services\PettyCashLedger::currentFund()?->id;

            return Inertia::render('PettyCashManagement/PettyCashes/Index', [
                'pettycashes' => $pettycashes,
                'latestEntryId' => $latestEntryId,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePettyCashRequest $request)
    {
        if(Auth::user()->can('create-petty-cashes')){
            $validated    = $request->validated();
            $existingFund = PettyCash::where('date', $validated['date'])
                ->where('created_by', creatorId())
                ->first();

            if ($existingFund) {
                return back()->withErrors(['date' => __('Petty cash fund already exists for this date.')]);
            }

            $unapprovedEntries = PettyCash::where('created_by', creatorId())
                ->where('status', 0)
                ->exists();

            if ($unapprovedEntries) {
                return redirect()->route('petty-cash-management.petty-cashes.index')->with('error', __('Please approve all previous petty cash entries before creating a new one.'));
            }

            $previousEntry  = \Workdo\PettyCashManagement\Services\PettyCashLedger::currentFund();
            $addedAmount    = $validated['added_amount'] ?? 0;

            $openingBalance = $previousEntry ? $previousEntry->closing_balance : 0;
            $closingBalance = $openingBalance + $addedAmount;
            $totalBalance   = $closingBalance;

            $pettycash = new PettyCash();
            $paths = [];
            try {
                // The fund and its supporting documents are saved together or not at all.
                app(AuditTrail::class)->created(function () use ($pettycash, $validated, $openingBalance, $addedAmount, $totalBalance, $closingBalance, $request, &$paths) {
                    $pettycash->date            = $validated['date'];
                    $pettycash->opening_balance = $openingBalance;
                    $pettycash->added_amount    = $addedAmount;
                    $pettycash->total_balance   = $totalBalance;
                    $pettycash->total_expense   = 0;
                    $pettycash->closing_balance = $closingBalance;
                    $pettycash->remarks         = $validated['remarks'] ?? null;
                    $pettycash->bank_account_id = $validated['bank_account_id'] ?? null;
                    $pettycash->status          = 0;
                    $pettycash->creator_id      = Auth::id();
                    $pettycash->created_by      = creatorId();
                    $pettycash->save();

                    app(PettyCashAttachmentService::class)->store(PettyCashAttachment::FUND, $pettycash, $request->file('attachments', []), $paths);

                    return $pettycash;
                });
            } catch (\Throwable $e) {
                app(PettyCashAttachmentService::class)->cleanup($paths);
                throw $e;
            }

            CreatePettyCash::dispatch($request, $pettycash);

            return redirect()->route('petty-cash-management.petty-cashes.index')->with('success', __('Petty cash fund created successfully.'));
        }
        return redirect()->route('petty-cash-management.petty-cashes.index')->with('error', __('Permission denied'));
    }

    public function update(UpdatePettyCashRequest $request, PettyCash $pettycash)
    {
        if(Auth::user()->can('edit-petty-cashes')){
            if (!$pettycash->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // An approved fund is already posted to the bank and the journal.
            if ((int) $pettycash->status === 1) {
                return redirect()->back()->with('error', __('Only draft petty cash funds can be edited.'));
            }

            $validated = $request->validated();

            if ($validated['date'] !== $pettycash->date) {
                $existingFund = PettyCash::where('date', $validated['date'])
                    ->where('created_by', creatorId())
                    ->where('id', '!=', $pettycash->id)
                    ->first();

                if ($existingFund) {
                    return back()->withErrors(['date' => __('Petty cash fund already exists for this date.')]);
                }
            }

            $addedAmount    = $validated['added_amount'] ?? 0;
            $openingBalance = $pettycash->opening_balance;
            // Corrections of closed months returned money to this fund; they stay when the top-up is changed.
            $totalBalance   = $openingBalance + $addedAmount + (float) $pettycash->corrected_amount;
            $closingBalance = $totalBalance - $pettycash->total_expense;

            $pettycash->date            = $validated['date'];
            $pettycash->opening_balance = $openingBalance;
            $pettycash->added_amount    = $addedAmount;
            $pettycash->total_balance   = $totalBalance;
            $pettycash->closing_balance = $closingBalance;
            $pettycash->remarks         = $validated['remarks'] ?? null;
            if (array_key_exists('bank_account_id', $validated)) {
                $pettycash->bank_account_id = $validated['bank_account_id'];
            }
            if (app(AuditTrail::class)->record($pettycash, 'changed', fn () => $pettycash->save(), status: '0') === false) {
                return redirect()->back()->with('error', __('Only draft petty cash funds can be edited.'));
            }

            UpdatePettyCash::dispatch($request, $pettycash);

            return redirect()->back()->with('success', __('Petty cash fund updated successfully.'));
        }
        return redirect()->back()->with('error', __('Permission denied'));
    }

    public function destroy(PettyCash $pettycash)
    {
        if(Auth::user()->can('delete-petty-cashes')){
            if (!$pettycash->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            if ((int) $pettycash->status === 1) {
                return redirect()->back()->with('error', __('Only draft petty cash funds can be deleted.'));
            }
            if ($pettycash->expenses()->exists()) {
                return redirect()->back()->with('error', __('This petty cash fund has spending recorded against it and cannot be deleted.'));
            }

            $deleted = app(AuditTrail::class)->record($pettycash, 'deleted', function () use ($pettycash) {
                DestroyPettyCash::dispatch($pettycash);

                return $pettycash->delete();
            }, status: '0');
            if ($deleted === false) {
                return redirect()->back()->with('error', __('Only draft petty cash funds can be deleted.'));
            }

            app(PettyCashAttachmentService::class)->removeAll(PettyCashAttachment::FUND, $pettycash);

            return redirect()->back()->with('success', __('The petty cash has been deleted.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cashes.index')->with('error', __('Permission denied'));
        }
    }

    public function approve(PettyCash $pettycash)
    {
        if(Auth::user()->can('approve-petty-cashes')){
            if (!$pettycash->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }

            try {
                // Bank debit, journal and status change are saved together or not at all.
                // The row lock stops a double click or a retry from approving (and debiting the bank) twice.
                app(AuditTrail::class)->record($pettycash, 'approved', function () use ($pettycash) {
                    $fund = PettyCash::whereKey($pettycash->id)->lockForUpdate()->first();

                    if (!$fund || (int) $fund->status !== 0) {
                        throw new \RuntimeException(__('This petty cash fund is already approved.'));
                    }

                    if (\Workdo\PettyCashManagement\Services\PettyCashLedger::accountingActive()) {
                        $ownBank = $fund->bank_account_id
                            && \Workdo\Account\Models\BankAccount::whereKey($fund->bank_account_id)->where('created_by', creatorId())->exists();
                        if (!$ownBank) {
                            throw new \RuntimeException(__('Choose the bank account the petty cash money comes from (Edit this fund), then approve it.'));
                        }
                    }

                    ApprovePettyCash::dispatch($fund);

                    $fund->status = 1;
                    $fund->save();
                });
            } catch (\Throwable $th) {
                // Plain RuntimeExceptions above are expected messages for the person; log everything else.
                if (get_class($th) !== \RuntimeException::class) {
                    report($th);
                }

                return redirect()->back()->with('error', $th instanceof \Illuminate\Database\QueryException
                    ? __('The petty cash fund could not be approved. Please try again.')
                    : $th->getMessage());
            }

            return redirect()->back()->with('success', __('Petty cash approved successfully.'));
        }
        return redirect()->back()->with('error', __('Permission denied'));
    }
}
