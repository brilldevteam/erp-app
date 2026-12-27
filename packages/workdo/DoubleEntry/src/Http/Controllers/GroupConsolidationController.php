<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\GroupConsolidation;
use Workdo\DoubleEntry\Services\GroupReporting;

/**
 * Finance phase 2 E2c (PROVISIONAL, Shakir #8 part 2): group adjustments, ownership confirmations and the group period
 * lock. Every action checks its own permission, the server lock and switches; the service rechecks the switch and member
 * access inside each transaction. Nothing is posted in any company's books.
 */
class GroupConsolidationController extends Controller
{
    public function __construct(private GroupConsolidation $consolidation)
    {
    }

    private function authorize(string $permission): int
    {
        abort_unless(Auth::user()->can($permission), 403);
        abort_unless(GroupConsolidation::ready(), 404);
        $home = (int) creatorId();
        if (!GroupConsolidation::on($home)) {
            throw ValidationException::withMessages(['enabled' => __('Group translation is switched off. Switch it on first.')]);
        }

        return $home;
    }

    public function index()
    {
        $home = $this->authorize('manage-group-reporting');
        $user = Auth::user();
        $this->consolidation->refreshProposals($home);

        return Inertia::render('DoubleEntry/GroupReporting/Consolidation', [
            'homeCurrency' => GroupReporting::currency($home),
            'members' => collect(app(\Workdo\DoubleEntry\Services\GroupTranslation::class)->members($home))->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'accounts' => collect($this->consolidation->groupAccounts($home))->map(fn ($a) => ['id' => $a['id'], 'label' => $a['code'].' - '.$a['name']])->values(),
            'lockedThrough' => $this->consolidation->lockedThrough($home),
            'locks' => $this->consolidation->lockHistory($home),
            'ownership' => $this->consolidation->ownership($home),
            'adjustments' => $this->consolidation->adjustments($home),
            'userId' => Auth::id(),
            'can' => [
                'adjust' => $user->can('manage-group-adjustments'), 'approve' => $user->can('approve-group-adjustments'),
                'ownership' => $user->can('manage-group-ownership'), 'lock' => $user->can('close-group-period'),
            ],
        ]);
    }

    public function closePeriod(Request $request)
    {
        $home = $this->authorize('close-group-period');
        $data = $request->validate(['closed_through' => 'required|date_format:Y-m-d', 'reason' => 'required|string|min:3|max:500']);
        $this->consolidation->closePeriod($home, $data['closed_through'], $data['reason']);

        return back()->with('success', __('Group period closed.'));
    }

    public function reopenPeriod(Request $request)
    {
        $home = $this->authorize('close-group-period');
        $data = $request->validate(['reason' => 'required|string|min:3|max:500']);
        $this->consolidation->reopenPeriod($home, $data['reason']);

        return back()->with('success', __('Group period reopened.'));
    }

    public function confirmOwnership(Request $request)
    {
        $home = $this->authorize('manage-group-ownership');
        $data = $request->validate(['member_company_id' => 'required|integer', 'percent' => 'required|numeric|min:0|max:100',
            'effective_from' => 'required|date_format:Y-m-d', 'evidence' => 'required|string|min:3|max:500']);
        $this->consolidation->confirmOwnership($home, (int) $data['member_company_id'], (float) $data['percent'], $data['effective_from'], $data['evidence']);

        return back()->with('success', __('Ownership confirmed.'));
    }

    public function storeAdjustment(Request $request)
    {
        $home = $this->authorize('manage-group-adjustments');
        $data = $request->validate([
            'period_from' => 'required|date_format:Y-m-d', 'period_to' => 'required|date_format:Y-m-d|after_or_equal:period_from', 'reason' => 'required|string|min:3|max:500', 'reference' => 'nullable|string|max:100',
            'carry_forward' => 'boolean', 'lines' => 'required|array|min:2|max:200', 'lines.*.group_account_id' => 'required|integer',
            'lines.*.member_company_id' => 'nullable|integer', 'lines.*.debit' => 'nullable|numeric|min:0|max:9999999999',
            'lines.*.credit' => 'nullable|numeric|min:0|max:9999999999', 'lines.*.description' => 'nullable|string|max:255',
        ]);
        $this->consolidation->createManual($home, $data['period_from'], $data['period_to'], $data['reason'], $data['reference'] ?? null,
            (bool) ($data['carry_forward'] ?? false), array_map(fn ($l) => array_intersect_key($l, array_flip(['group_account_id', 'member_company_id', 'debit', 'credit', 'description'])), $data['lines']));

        return back()->with('success', __('Group adjustment saved as a draft. Another user must post it. Nothing is posted in any company.'));
    }

    public function propose(Request $request)
    {
        $home = $this->authorize('manage-group-adjustments');
        $data = $request->validate(['member_company_id' => 'required|integer', 'kind' => 'required|in:elimination_balance,elimination_trade',
            'period_from' => 'required|date_format:Y-m-d', 'period_to' => 'required|date_format:Y-m-d|after_or_equal:period_from']);
        $this->consolidation->propose($home, (int) $data['member_company_id'], $data['kind'], $data['period_from'], $data['period_to']);

        return back()->with('success', __('Elimination proposed as a draft. Review the differences; another user must post it.'));
    }

    public function postAdjustment(int $adjustment)
    {
        $home = $this->authorize('approve-group-adjustments');
        $this->consolidation->post($home, $adjustment);

        return back()->with('success', __('Group adjustment posted.'));
    }

    public function discardAdjustment(int $adjustment)
    {
        $home = $this->authorize('manage-group-adjustments');
        $this->consolidation->discard($home, $adjustment, Auth::user()->can('approve-group-adjustments'));

        return back()->with('success', __('Draft group adjustment discarded.'));
    }

    public function cancelAdjustment(Request $request, int $adjustment)
    {
        $home = $this->authorize('approve-group-adjustments');
        $data = $request->validate(['period_from' => 'required|date_format:Y-m-d', 'period_to' => 'required|date_format:Y-m-d|after_or_equal:period_from', 'reason' => 'required|string|min:3|max:500']);
        $this->consolidation->cancel($home, $adjustment, $data['period_from'], $data['period_to'], $data['reason']);

        return back()->with('success', __('Group adjustment cancelled by a posted compensating entry.'));
    }
}
