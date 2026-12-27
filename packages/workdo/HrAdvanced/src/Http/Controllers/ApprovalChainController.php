<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\ApprovalChainRequest;
use Workdo\HrAdvanced\Http\Requests\ApprovalStepRequest;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalStep;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Approval\ApprovalOptions;
use Workdo\HrAdvanced\Services\Approval\ConditionEvaluator;

/**
 * Approval chains (editable placeholders until HR confirms the approvers). All routes need manage-hra-approval-chains.
 * Editing a chain never changes a request that already started: started requests hold their own snapshot of the steps.
 * Same `position` = parallel steps (all must approve before the next position opens). Positions are kept dense (1..n).
 *
 * Condition: {field: string (days|amount), operator: '>'|'>='|'<'|'<='|'=', setting?: string (company setting key), value?: number}|null
 * StepRow: {id, position, name_en, name_ar|null, kind (approve|checklist), form_section|null, approver_type (role|direct_superior|department_head|fixed_user),
 *           role_id|null, role_label|null, user_id|null, user_name|null, condition: Condition, escalation_user_id|null, escalation_user_name|null,
 *           is_placeholder: bool (approver not set)}
 * ChainRow: {id, code, name_en, name_ar|null, description|null, is_active, is_placeholder, steps_count, placeholder_steps_count, open_requests}
 *
 * index GET hra.approvals.chains.index (/hr-advanced/approvals/chains) -> 'HrAdvanced/Approvals/Chains/Index'
 *   props: rows: ChainRow[] (all chains of the company, no pagination: 9 seeded plus any added), permissions: {manage: true}
 * edit GET hra.approvals.chains.edit ({chain}) -> 'HrAdvanced/Approvals/Chains/Edit'
 *   props: chain: ChainRow, steps: StepRow[] (ordered by position, id),
 *          options: {roles: Array<{id, name, label}>, users: Array<{id, name}>, kinds: string[], approver_types: string[], operators: string[],
 *                    condition_fields: string[] (days, amount), condition_settings: Array<{key, value: string|null, is_confirmed: bool}>},
 *          permissions: {manage: true}
 * update PUT hra.approvals.chains.update ({chain}). Body: name_en (required), name_ar?, description?. Redirects back.
 * toggle POST hra.approvals.chains.toggle ({chain}). Flips is_active. An inactive chain refuses new requests. Redirects back.
 * storeStep POST hra.approvals.chains.steps.store ({chain}). Body: StepBody. Appends at the end unless position is given
 *   (an existing position joins that parallel group).
 * updateStep PUT hra.approvals.chains.steps.update ({chain}/{step}). Body: StepBody.
 * destroyStep DELETE hra.approvals.chains.steps.destroy ({chain}/{step}). The last remaining step cannot be deleted.
 * reorder POST hra.approvals.chains.steps.reorder ({chain}). Body: steps: Array<{id, position}> covering every step of the chain.
 * StepBody: name_en (req), name_ar?, kind (approve|checklist), form_section? (a-z0-9_), approver_type, role_id? (roles of this company; null = not set yet),
 *           user_id? (fixed_user; users of this company), escalation_user_id?, position?, condition? {field, operator, setting? | value?}.
 *           role_id is dropped unless approver_type = role; user_id is dropped unless approver_type = fixed_user.
 * After every step change the chain's is_placeholder flag clears when every role / fixed-user step has an approver.
 */
class ApprovalChainController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $chains = HrApprovalChain::forCompany($cid)->orderBy('id')->get();
        $steps = HrApprovalStep::forCompany($cid)->get()->groupBy('chain_id');
        $open = HrApprovalRequest::forCompany($cid)->whereIn('status', ['pending', 'returned'])->select('chain_id', DB::raw('count(*) as n'))->groupBy('chain_id')->pluck('n', 'chain_id');

        return Inertia::render('HrAdvanced/Approvals/Chains/Index', [
            'rows' => $chains->map(fn ($c) => $this->chainRow($c, $steps->get($c->id) ?? collect(), (int) ($open[$c->id] ?? 0)))->values(),
            'permissions' => ['manage' => true],
        ]);
    }

    public function edit(int $chain)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $model = $this->chainOrFail($chain);
        $steps = $model->steps()->get();
        $roles = ApprovalOptions::roles($cid);
        $roleLabels = collect($roles)->pluck('label', 'id');
        $userIds = $steps->pluck('user_id')->merge($steps->pluck('escalation_user_id'))->filter()->unique();
        $userNames = \App\Models\User::whereIn('id', $userIds)->pluck('name', 'id');

        return Inertia::render('HrAdvanced/Approvals/Chains/Edit', [
            'chain' => $this->chainRow($model, $steps, HrApprovalRequest::forCompany($cid)->where('chain_id', $model->id)->whereIn('status', ['pending', 'returned'])->count()),
            'steps' => $steps->map(fn (HrApprovalStep $s) => [
                'id' => $s->id, 'position' => $s->position, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar, 'kind' => $s->kind,
                'form_section' => $s->form_section, 'approver_type' => $s->approver_type,
                'role_id' => $s->role_id, 'role_label' => $s->role_id ? ($roleLabels[$s->role_id] ?? null) : null,
                'user_id' => $s->user_id, 'user_name' => $s->user_id ? ($userNames[$s->user_id] ?? null) : null,
                'condition' => $s->condition,
                'escalation_user_id' => $s->escalation_user_id, 'escalation_user_name' => $s->escalation_user_id ? ($userNames[$s->escalation_user_id] ?? null) : null,
                'is_placeholder' => $s->approverMissing(),
            ])->values(),
            'options' => [
                'roles' => $roles,
                'users' => ApprovalOptions::users($cid),
                'kinds' => HrApprovalStep::KINDS,
                'approver_types' => HrApprovalStep::APPROVER_TYPES,
                'operators' => ConditionEvaluator::OPERATORS,
                'condition_fields' => ['days', 'amount'],
                'condition_settings' => collect([HrSetting::GM_LEAVE_DAYS, HrSetting::GM_LOAN_AMOUNT])->map(fn ($key) => [
                    'key' => $key, 'value' => HrSetting::get($cid, $key), 'is_confirmed' => HrSetting::isConfirmed($cid, $key),
                ])->all(),
            ],
            'permissions' => ['manage' => true],
        ]);
    }

    public function update(ApprovalChainRequest $request, int $chain)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $this->chainOrFail($chain)->update($request->validated());

        return back()->with('success', __('The chain has been saved.'));
    }

    public function toggle(int $chain)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $model = $this->chainOrFail($chain);
        $model->update(['is_active' => !$model->is_active]);

        return back()->with('success', $model->is_active ? __('The chain is active.') : __('The chain is switched off.'));
    }

    public function storeStep(ApprovalStepRequest $request, int $chain)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $model = $this->chainOrFail($chain);
        DB::transaction(function () use ($request, $model) {
            HrApprovalChain::forCompany($this->cid())->lockForUpdate()->find($model->id);
            $max = (int) HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->max('position');
            $position = $request->filled('position') ? min((int) $request->input('position'), $max + 1) : $max + 1;
            $step = HrApprovalStep::createForCompany($this->cid(), $this->stepData($request) + ['chain_id' => $model->id, 'position' => $position], auth()->id());
            $step->forceFill(['is_placeholder' => $step->approverMissing()])->save();
            $this->normalise($model);
            $model->refreshPlaceholderFlag();
        });

        return back()->with('success', __('The step has been added.'));
    }

    public function updateStep(ApprovalStepRequest $request, int $chain, int $step)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $model = $this->chainOrFail($chain);
        $row = HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->findOrFail($step);
        DB::transaction(function () use ($request, $model, $row) {
            $row->fill($this->stepData($request));
            if ($request->filled('position')) {
                $max = (int) HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->max('position');
                $row->position = min((int) $request->input('position'), $max + 1);
            }
            $row->is_placeholder = $row->approverMissing();
            $row->save();
            $this->normalise($model);
            $model->refreshPlaceholderFlag();
        });

        return back()->with('success', __('The step has been saved.'));
    }

    public function destroyStep(int $chain, int $step)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $model = $this->chainOrFail($chain);
        $row = HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->findOrFail($step);
        if (HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->count() <= 1) {
            throw ValidationException::withMessages(['step' => __('A chain needs at least one step.')]);
        }
        DB::transaction(function () use ($model, $row) {
            $row->delete();
            $this->normalise($model);
            $model->refreshPlaceholderFlag();
        });

        return back()->with('success', __('The step has been removed.'));
    }

    public function reorder(int $chain)
    {
        if (!$this->can('manage-hra-approval-chains')) {
            return $this->denied();
        }
        $model = $this->chainOrFail($chain);
        $data = request()->validate([
            'steps' => ['required', 'array', 'min:1', 'max:100'],
            'steps.*.id' => ['required', 'integer', 'distinct'],
            'steps.*.position' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $ids = HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $given = collect($data['steps'])->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        if ($ids !== $given) {
            throw ValidationException::withMessages(['steps' => __('The list must contain every step of the chain.')]);
        }
        DB::transaction(function () use ($data, $model) {
            foreach ($data['steps'] as $item) {
                HrApprovalStep::forCompany($this->cid())->where('chain_id', $model->id)->whereKey((int) $item['id'])->update(['position' => (int) $item['position']]);
            }
            $this->normalise($model);
        });

        return back()->with('success', __('The order has been saved.'));
    }

    // ------------------------------------------------------------------

    private function chainOrFail(int $id): HrApprovalChain
    {
        return HrApprovalChain::forCompany($this->cid())->findOrFail($id);
    }

    private function chainRow(HrApprovalChain $c, $steps, int $open): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'name_en' => $c->name_en, 'name_ar' => $c->name_ar, 'description' => $c->description,
            'is_active' => (bool) $c->is_active, 'is_placeholder' => (bool) $c->is_placeholder,
            'steps_count' => $steps->count(),
            'placeholder_steps_count' => $steps->filter(fn ($s) => $s->approverMissing())->count(),
            'open_requests' => $open,
        ];
    }

    /** Step fields from the validated request; the approver columns follow the approver type. */
    private function stepData(ApprovalStepRequest $request): array
    {
        $data = $request->validated();
        $type = $data['approver_type'];
        $condition = $data['condition'] ?? null;
        if (is_array($condition)) {
            $condition = array_filter([
                'field' => $condition['field'], 'operator' => $condition['operator'],
                'setting' => $condition['setting'] ?? null, 'value' => !empty($condition['setting']) ? null : ($condition['value'] ?? null),
            ], fn ($v) => $v !== null);
        }

        return [
            'name_en' => $data['name_en'], 'name_ar' => $data['name_ar'] ?? null, 'kind' => $data['kind'],
            'form_section' => $data['form_section'] ?? null, 'approver_type' => $type,
            'role_id' => $type === 'role' ? ($data['role_id'] ?? null) : null,
            'user_id' => $type === 'fixed_user' ? ($data['user_id'] ?? null) : null,
            'escalation_user_id' => $data['escalation_user_id'] ?? null,
            'condition' => $condition ?: null,
        ];
    }

    /** Positions become 1..n again (the same position stays one parallel group). */
    private function normalise(HrApprovalChain $chain): void
    {
        $steps = HrApprovalStep::forCompany($this->cid())->where('chain_id', $chain->id)->orderBy('position')->orderBy('id')->get();
        $map = [];
        foreach ($steps->pluck('position')->unique()->values() as $index => $old) {
            $map[$old] = $index + 1;
        }
        foreach ($steps as $s) {
            if ($s->position !== $map[$s->position]) {
                $s->forceFill(['position' => $map[$s->position]])->save();
            }
        }
    }
}
