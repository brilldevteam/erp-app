<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrLeaveReturnItem;
use Workdo\HrAdvanced\Services\Leave\RejoinService;

/**
 * Re-joining: record the actual return, delay days, hand-back checklist, delay treatment. {leave} = Hrm leave_applications.id.
 * Needs record-hra-rejoin. Closing a leave while checklist items are outstanding needs manage-hra-leave plus a reason.
 * Kinds with a checklist: annual business emergency unpaid maternity hajj omrah (sick and local simply end with "back to work"; undertime has no re-joining).
 * delay_days = actual return - approved end - 1 (never negative; holidays excluded when the policy says counts_holidays_in_delay = false).
 *
 * form GET hra.leave.rejoin.form ({leave}) -> Inertia 'HrAdvanced/Leave/Rejoin'
 *   props: leave: {id, kind, state, employee: {id, employee_no, name}, start_date, end_date, days, approved_end_date},
 *          checklist: Array<{item, status: returned|not_applicable|outstanding, confirmed_at|null, notes}>,
 *          policy: {counts_holidays_in_delay: bool}|null, suggested_return_date: 'Y-m-d' (the day after the approved end, or today when that is still ahead),
 *          today: 'Y-m-d', options: {delay_treatments: ['unpaid','annual_balance','none'], checklist_items: string[], checklist_statuses: string[]},
 *          permissions: {record: true, confirm_outstanding: bool (manage-hra-leave)}
 * preview GET hra.leave.rejoin.preview ({leave})?actual_return_date=Y-m-d -> JSON {delay_days: int, needs_treatment: bool}
 * store POST hra.leave.rejoin.store ({leave}) body: actual_return_date, delay_treatment? (required when delay > 0: unpaid|annual_balance|none),
 *   notes?, confirm_outstanding? (bool), override_reason? (required with confirm_outstanding). Redirects to hra.leave.show.
 * item PUT hra.leave.rejoin.item ({leave}/{item}) body: status (returned|not_applicable|outstanding), notes?  (item = equipment|keys|laptop|sim|passport|vehicle|accommodation_keys|other)
 */
class RejoinController extends HrAdvancedController
{
    public function __construct(private RejoinService $rejoin)
    {
    }

    public function form(int $leave)
    {
        if (!$this->can('record-hra-rejoin')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $detail = $this->detailOrFail($leave);
        $employee = $this->employee($detail->employee_id);
        $name = $employee->user_id ? DB::table('users')->where('id', $employee->user_id)->value('name') : null;
        $policy = $detail->policy_id ? HrLeavePolicy::forCompany($cid)->find($detail->policy_id) : null;
        $end = $detail->application->end_date->format('Y-m-d');
        $suggested = min(now()->parse($end)->addDay()->toDateString(), now()->toDateString());

        return Inertia::render('HrAdvanced/Leave/Rejoin', [
            'leave' => [
                'id' => $detail->leave_application_id, 'kind' => $detail->kind, 'state' => $detail->state,
                'employee' => ['id' => $employee->id, 'employee_no' => $employee->employee_id, 'name' => $name],
                'start_date' => $detail->application->start_date->format('Y-m-d'), 'end_date' => $end, 'days' => (float) $detail->days, 'approved_end_date' => $end,
            ],
            'checklist' => $detail->state === 'approved' ? $this->rejoin->checklist($cid, $detail)->map(fn ($i) => [
                'item' => $i->item, 'status' => $i->status, 'confirmed_at' => $i->confirmed_at?->format('Y-m-d H:i'), 'notes' => $i->notes,
            ])->values() : [],
            'policy' => $policy ? ['counts_holidays_in_delay' => (bool) $policy->counts_holidays_in_delay] : null,
            'suggested_return_date' => $suggested,
            'today' => now()->toDateString(),
            'options' => ['delay_treatments' => HrLeaveDetail::DELAY_TREATMENTS, 'checklist_items' => HrLeaveReturnItem::ITEMS, 'checklist_statuses' => HrLeaveReturnItem::STATUSES],
            'permissions' => ['record' => true, 'confirm_outstanding' => $this->can('manage-hra-leave')],
        ]);
    }

    public function preview(int $leave)
    {
        if (!$this->can('record-hra-rejoin')) {
            return response()->json(['message' => __('Permission denied')], 403);
        }
        $detail = $this->detailOrFail($leave);
        $date = request('actual_return_date');
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['delay_days' => 0, 'needs_treatment' => false]);
        }
        $delay = $this->rejoin->delayDays($this->cid(), $detail, $detail->application->end_date, $date);

        return response()->json(['delay_days' => $delay, 'needs_treatment' => $delay > 0]);
    }

    public function store(int $leave)
    {
        if (!$this->can('record-hra-rejoin')) {
            return $this->denied();
        }
        $this->detailOrFail($leave);
        $data = request()->validate([
            'actual_return_date' => ['required', 'date_format:Y-m-d'],
            'delay_treatment' => ['nullable', Rule::in(HrLeaveDetail::DELAY_TREATMENTS)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'confirm_outstanding' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->rejoin->record($this->cid(), Auth::user(), $leave, $data, $this->can('manage-hra-leave'));

        return redirect()->route('hra.leave.show', $leave)->with('success', __('The return has been recorded.'));
    }

    public function item(int $leave, string $item)
    {
        if (!$this->can('record-hra-rejoin') && !$this->can('manage-hra-leave')) {
            return $this->denied();
        }
        $detail = $this->detailOrFail($leave);
        abort_unless(in_array($item, HrLeaveReturnItem::ITEMS, true), 404);
        $data = request()->validate(['status' => ['required', Rule::in(HrLeaveReturnItem::STATUSES)], 'notes' => ['nullable', 'string', 'max:1000']]);
        $this->rejoin->updateItem($this->cid(), Auth::user(), $detail, $item, $data['status'], $data['notes'] ?? null);

        return back()->with('success', __('Saved.'));
    }

    private function detailOrFail(int $leaveId): HrLeaveDetail
    {
        $detail = HrLeaveDetail::forCompany($this->cid())->where('leave_application_id', $leaveId)->with('application')->firstOrFail();
        $this->employee($detail->employee_id);
        abort_unless($detail->application && (int) $detail->application->created_by === $this->cid(), 404);

        return $detail;
    }
}
