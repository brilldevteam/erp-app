<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\ApprovalDelegationRequest;
use Workdo\HrAdvanced\Models\HrApprovalDelegation;
use Workdo\HrAdvanced\Services\Approval\ApprovalOptions;

/**
 * Delegations: a user hands their approvals to someone else for a date range (both days included). One hop only: the delegate
 * acts for the delegator, but whatever was delegated TO the delegate is not passed on again. Every signed-in user manages their
 * own delegations; seeing or creating other people's needs manage-hra-delegations.
 *
 * Person: {id, name}
 * DelegationRow: {id, user: Person, delegate: Person, starts_on (Y-m-d), ends_on (Y-m-d), reason|null, is_active, is_current (active and today inside the range),
 *                 can_revoke: bool}
 *
 * index GET hra.approvals.delegations (/hr-advanced/approvals/delegations) -> Inertia 'HrAdvanced/Approvals/Delegations'
 *   query: scope=mine|all (all needs manage-hra-delegations; default mine), per_page
 *   props: scope: 'mine'|'all', rows: paginator<DelegationRow> (newest first; mine = delegations where I am the delegator),
 *          delegated_to_me: DelegationRow[] (current delegations where I am the delegate),
 *          users: Array<{id, name}> (active users of the company; without me unless I can manage others),
 *          permissions: {manage_others: bool}
 * store POST hra.approvals.delegations.store. Body: delegate_user_id (req), starts_on (Y-m-d), ends_on (Y-m-d, >= starts_on and >= today), reason?,
 *   user_id? (the delegator; only honoured with manage-hra-delegations, otherwise the signed-in user is used). The delegate must differ from the delegator, a manager cannot name themself as delegate of another person,
 *   and the range is at most 90 days (ends_on <= starts_on + 89 days).
 * revoke POST hra.approvals.delegations.revoke ({delegation}). Switches it off (history kept). Own, or any with manage-hra-delegations.
 */
class ApprovalDelegationController extends HrAdvancedController
{
    public function index()
    {
        $user = Auth::user();
        $cid = $this->cid();
        $manage = $this->can('manage-hra-delegations');
        $scope = request('scope') === 'all' && $manage ? 'all' : 'mine';

        $rows = HrApprovalDelegation::forCompany($cid)->with(['user:id,name', 'delegate:id,name'])
            ->when($scope === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('id')->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($d) => $this->row($d, $manage)));

        $today = now()->toDateString();
        $toMe = HrApprovalDelegation::forCompany($cid)->with(['user:id,name', 'delegate:id,name'])->where('delegate_user_id', $user->id)
            ->where('is_active', true)->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)
            ->orderBy('ends_on')->get()->map(fn ($d) => $this->row($d, $manage))->values();

        return Inertia::render('HrAdvanced/Approvals/Delegations', [
            'scope' => $scope,
            'rows' => $rows,
            'delegated_to_me' => $toMe,
            'users' => collect(ApprovalOptions::users($cid))->when(!$manage, fn ($c) => $c->reject(fn ($u) => $u['id'] === $user->id))->values(),
            'permissions' => ['manage_others' => $manage],
        ]);
    }

    public function store(ApprovalDelegationRequest $request)
    {
        $data = $request->validated();
        $delegator = $request->delegatorId();
        HrApprovalDelegation::createForCompany($this->cid(), [
            'user_id' => $delegator, 'delegate_user_id' => (int) $data['delegate_user_id'], 'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'], 'reason' => $data['reason'] ?? null, 'is_active' => true,
        ], Auth::id());

        return back()->with('success', __('The delegation has been saved.'));
    }

    public function revoke(int $delegation)
    {
        $row = HrApprovalDelegation::forCompany($this->cid())->findOrFail($delegation);
        if ((int) $row->user_id !== (int) Auth::id() && !$this->can('manage-hra-delegations')) {
            return $this->denied();
        }
        $row->update(['is_active' => false]);

        return back()->with('success', __('The delegation has been switched off.'));
    }

    private function row(HrApprovalDelegation $d, bool $manage): array
    {
        return [
            'id' => $d->id,
            'user' => ['id' => (int) $d->user_id, 'name' => $d->user?->name],
            'delegate' => ['id' => (int) $d->delegate_user_id, 'name' => $d->delegate?->name],
            'starts_on' => $d->starts_on->toDateString(), 'ends_on' => $d->ends_on->toDateString(), 'reason' => $d->reason,
            'is_active' => (bool) $d->is_active, 'is_current' => $d->isCurrent(),
            'can_revoke' => $d->is_active && ($manage || (int) $d->user_id === (int) Auth::id()),
        ];
    }
}
