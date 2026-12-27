<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Models\PettyCash;
use App\Models\User;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Services\PettyCashCorrectionService;
use Workdo\PettyCashManagement\Services\PettyCashLedger;
use Illuminate\Http\Request;

class PettyCashExpenseController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-petty-cash-expenses')){
            $pettycashexpenses = PettyCashExpense::query()
                ->with(['request.user:id,name', 'request.category:id,name', 'reimbursement.user:id,name', 'reimbursement.category:id,name', 'approver:id,name', 'pettyCash', 'correction.user:id,name'])
                // The day of its own journal: spending of a closed month is corrected instead of deleted.
                ->addSelect(['journal_date' => \Illuminate\Support\Facades\DB::table('journal_entries')->selectRaw('MIN(journal_date)')
                    ->whereColumn('reference_id', 'petty_cash_expenses.id')->where('reference_type', 'petty_cash_expense')->where('status', 'posted')
                    ->whereColumn('journal_entries.created_by', 'petty_cash_expenses.created_by')])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-petty-cash-expenses')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-petty-cash-expenses')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('user_name') && request('user_name') !== '', function($q) {
                    $q->where(function($query) {
                        $query->whereHas('request.user', fn($userQuery) => $userQuery->where('name', 'like', '%' . request('user_name') . '%'))
                              ->orWhereHas('reimbursement.user', fn($userQuery) => $userQuery->where('name', 'like', '%' . request('user_name') . '%'));
                    });
                })
                ->when(request('type') !== null && request('type') !== '', fn($q) => $q->where('type', request('type')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('request_number') && request('request_number') !== '', fn($q) => $q->whereHas('request', fn($query) => $query->where('request_number', request('request_number'))))
                ->when(request('reimbursement_number') && request('reimbursement_number') !== '', fn($q) => $q->whereHas('reimbursement', fn($query) => $query->where('reimbursement_number', request('reimbursement_number'))))
                ->when(request('pettycash_number') && request('pettycash_number') !== '', fn($q) => $q->whereHas('pettyCash', fn($query) => $query->where('pettycash_number', request('pettycash_number'))))
                ->when(request('pettycash_id') && request('pettycash_id') !== '', fn($q) => $q->where('pettycash_id', request('pettycash_id')))
                ->when(in_array(request('sort'), ['amount', 'approved_at', 'type'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

                $pettyCashRequest = PettyCashRequest::where('created_by', creatorId())->select('id', 'request_number')->whereNotNull('request_number')->get();
                $reimbursement    = PettyCashReimbursement::where('created_by', creatorId())->select('id', 'reimbursement_number')->whereNotNull('reimbursement_number')->get();
                $pettyCash        = PettyCash::where('created_by', creatorId())->select('id', 'pettycash_number')->whereNotNull('pettycash_number')->get();
                $users            = User::where('created_by', creatorId())->select('id', 'name')->emp()->get();

            return Inertia::render('PettyCashManagement/PettyCashExpenses/Index', [
                'pettycashexpenses' => $pettycashexpenses,
                'pettycashrequests' => $pettyCashRequest,
                'reimbursements'    => $reimbursement,
                'pettycashes'       => $pettyCash,
                'users'             => $users,
                'closedThrough'     => PettyCashLedger::accountingActive() ? app(\Workdo\Account\Services\PeriodLock::class)->closedThrough((int) creatorId()) : null,
                'canCorrect'        => Auth::user()->can('delete-petty-cash-requests') || Auth::user()->can('delete-reimbursements'),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    /**
     * Approved spending of a closed month: the money goes back to the fund with an opposite journal in an open month.
     * The right is the one that deletes the request or reimbursement of the spending.
     */
    public function correct(Request $request, PettyCashExpense $pettycashexpense, PettyCashCorrectionService $corrections)
    {
        $right = $pettycashexpense->reimbursement_id ? 'delete-reimbursements' : 'delete-petty-cash-requests';
        if (!Auth::user()->can($right) || !Auth::user()->can('manage-any-petty-cash-expenses') || (int) $pettycashexpense->created_by !== (int) creatorId()) {
            return back()->with('error', __('Permission denied'));
        }
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:1000',
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        try {
            $corrections->correct($pettycashexpense, $validated['reason'], $validated['date'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('The spending was corrected and the money returned to the fund.'));
    }
}
