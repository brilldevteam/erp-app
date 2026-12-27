<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\ApprovalSettingsRequest;
use Workdo\HrAdvanced\Models\HrDepartmentHead;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Approval\ApprovalOptions;
use Workdo\Hrm\Models\Department;

/**
 * Approval settings: thresholds, escalation and department heads. All routes need manage-hra-approval-chains.
 * Values are PLACEHOLDERS until HR saves them (is_confirmed false -> show "not confirmed").
 *
 * index GET hra.approvals.settings (/hr-advanced/approvals/settings) -> Inertia 'HrAdvanced/Approvals/Settings'
 *   props: settings: {approval_gm_leave_days: S, approval_gm_loan_amount: S, approval_escalation_working_days: S, approval_escalation_user_id: S}
 *            where S = {value: string|null, is_confirmed: bool}   (leave days: the General manager signs leave over this many days;
 *            loan amount: the General manager signs loans over this amount; escalation days: working days before a reminder, and again before
 *            escalation; escalation user: default escalation target, a user id as text),
 *          departments: Array<{id, name, head_user_id|null, head_name|null}> (all Hrm departments of the company),
 *          users: Array<{id, name}> (active users of the company),
 *          permissions: {manage: true}
 * update PUT hra.approvals.settings.update. Body: approval_gm_leave_days (number 0-3650), approval_gm_loan_amount (number >= 0),
 *   approval_escalation_working_days (int 1-30), approval_escalation_user_id? (a user of this company). Saving marks all four confirmed.
 * heads PUT hra.approvals.settings.heads. Body: heads: Array<{department_id, user_id|null}> (null clears the head). Departments and users of this company only.
 */
class ApprovalSettingsController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $settings = [];
        foreach (array_keys(HrSetting::DEFAULTS) as $key) {
            $settings[$key] = ['value' => HrSetting::get($cid, $key), 'is_confirmed' => HrSetting::isConfirmed($cid, $key)];
        }
        $heads = HrDepartmentHead::forCompany($cid)->pluck('user_id', 'department_id');
        $names = \App\Models\User::whereIn('id', $heads->values())->pluck('name', 'id');

        return Inertia::render('HrAdvanced/Approvals/Settings', [
            'settings' => $settings,
            'departments' => Department::where('created_by', $cid)->orderBy('department_name')->get(['id', 'department_name'])->map(fn ($d) => [
                'id' => $d->id, 'name' => $d->department_name,
                'head_user_id' => $heads[$d->id] ?? null, 'head_name' => isset($heads[$d->id]) ? ($names[$heads[$d->id]] ?? null) : null,
            ])->values(),
            'users' => ApprovalOptions::users($cid),
            'permissions' => ['manage' => true],
        ]);
    }

    public function update(ApprovalSettingsRequest $request)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $data = $request->validated();
        DB::transaction(function () use ($data) {
            foreach (array_keys(HrSetting::DEFAULTS) as $key) {
                HrSetting::put($this->cid(), $key, $data[$key] ?? null, true, auth()->id());
            }
        });

        return back()->with('success', __('The settings have been saved.'));
    }

    public function heads()
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $data = request()->validate([
            'heads' => ['required', 'array', 'max:500'],
            'heads.*.department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('created_by', $cid)],
            'heads.*.user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($w) => $w->where('id', $cid)->orWhere('created_by', $cid)))],
        ]);
        DB::transaction(function () use ($data, $cid) {
            foreach ($data['heads'] as $item) {
                $row = HrDepartmentHead::forCompany($cid)->where('department_id', $item['department_id'])->first();
                if (empty($item['user_id'])) {
                    $row?->delete();
                } elseif ($row) {
                    $row->update(['user_id' => $item['user_id']]);
                } else {
                    HrDepartmentHead::createForCompany($cid, ['department_id' => $item['department_id'], 'user_id' => $item['user_id']], auth()->id());
                }
            }
        });

        return back()->with('success', __('The department heads have been saved.'));
    }
}
