<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\Hrm\Models\LeaveType;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;

/**
 * Leave policies: one company-wide default per kind plus optional ones narrowed by grade and/or establishment.
 * Resolution for an employee = most specific match (grade+establishment, establishment, grade, default). Needs manage-hra-leave-policies.
 * Numbers HR has not confirmed are NULL (entitlement_days_per_year NULL => `values_unconfirmed` true: show "policy values not confirmed").
 *
 * PolicyRow: {id, kind, leave_type_id|null, leave_type_name|null, grade_id|null, grade: Opt|null, establishment_id|null, establishment: {id,name_en,name_ar}|null,
 *             is_default (no grade and no establishment), is_paid: yes|no|per_hr, entitlement_days_per_year|null, accrual: none|monthly|yearly, paid_days|null,
 *             max_days_per_request|null, max_requests_per_year|null, day_basis: calendar|working, half_day_allowed, requires_attachment, requires_reason,
 *             once_in_service, female_only, excess_from_annual, counts_holidays_in_delay, ticket_mode: none|company|allowance|employee_choice, notes|null,
 *             is_active, values_unconfirmed}
 *
 * index GET hra.leave.policies.index -> Inertia 'HrAdvanced/Leave/Policies/Index'
 *   props: policies: paginator<PolicyRow> (filters: kind, only_unconfirmed=1, per_page), filters: {kind, only_unconfirmed, per_page},
 *          unconfirmed_count: int (policies with no entitlement), options: {kinds, paid: string[], accruals, day_bases, ticket_modes,
 *          grades: Opt[], establishments: Opt[], leave_types: Array<{id, name}>}
 * store POST hra.leave.policies.store  body: kind, grade_id?, establishment_id?, leave_type_id? (defaults to the kind's default policy leave type), plus the policy fields
 * update PUT hra.leave.policies.update ({policy}) body: the policy fields (kind, grade and establishment cannot change)
 * destroy DELETE hra.leave.policies.destroy ({policy}) - default policies (no grade, no establishment) cannot be deleted
 */
class LeavePolicyController extends HrAdvancedController
{
    public function __construct(private LeavePolicyResolver $resolver)
    {
    }

    public function index()
    {
        if (!$this->can('manage-hra-leave-policies')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $this->resolver->ensureDefaults($cid);
        $kind = in_array(request('kind'), HrLeavePolicy::KINDS, true) ? request('kind') : '';
        $onlyUnconfirmed = request()->boolean('only_unconfirmed');

        $rows = HrLeavePolicy::forCompany($cid)->with(['leaveType:id,name', 'grade:id,name_en,name_ar', 'establishment:id,name_en,name_ar'])
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->when($onlyUnconfirmed, fn ($q) => $q->whereNull('entitlement_days_per_year'))
            ->orderByRaw("FIELD(kind, '" . implode("','", HrLeavePolicy::KINDS) . "')")->orderBy('grade_id')->orderBy('establishment_id')
            ->paginate($this->paginationSize(30))->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($p) => self::row($p)));

        return Inertia::render('HrAdvanced/Leave/Policies/Index', [
            'policies' => $rows,
            'filters' => ['kind' => $kind, 'only_unconfirmed' => $onlyUnconfirmed, 'per_page' => $this->paginationSize(30)],
            'unconfirmed_count' => HrLeavePolicy::forCompany($cid)->whereNull('entitlement_days_per_year')->count(),
            'options' => [
                'kinds' => HrLeavePolicy::KINDS, 'paid' => HrLeavePolicy::PAID, 'accruals' => HrLeavePolicy::ACCRUALS, 'day_bases' => HrLeavePolicy::DAY_BASES,
                'ticket_modes' => HrLeavePolicy::TICKET_MODES, 'grades' => $this->masterOptions(['grade'])['grade'], 'establishments' => $this->establishmentOptions(),
                'leave_types' => LeaveType::where('created_by', $cid)->orderBy('name')->get(['id', 'name'])->all(),
            ],
        ]);
    }

    public function store()
    {
        if (!$this->can('manage-hra-leave-policies')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $data = $this->validated(true);
        $this->assertScope($cid, $data['kind'], $data['grade_id'] ?? null, $data['establishment_id'] ?? null, null);
        if (empty($data['leave_type_id'])) {
            $data['leave_type_id'] = HrLeavePolicy::forCompany($cid)->where('kind', $data['kind'])->whereNull('grade_id')->whereNull('establishment_id')->value('leave_type_id');
        }
        HrLeavePolicy::createForCompany($cid, $data, auth()->id());

        return back()->with('success', __('The leave policy has been saved.'));
    }

    public function update(int $policy)
    {
        if (!$this->can('manage-hra-leave-policies')) {
            return $this->denied();
        }
        $model = HrLeavePolicy::forCompany($this->cid())->findOrFail($policy);
        $data = $this->validated(false);
        $model->update($data);

        return back()->with('success', __('The leave policy has been saved.'));
    }

    public function destroy(int $policy)
    {
        if (!$this->can('manage-hra-leave-policies')) {
            return $this->denied();
        }
        $model = HrLeavePolicy::forCompany($this->cid())->findOrFail($policy);
        if ($model->grade_id === null && $model->establishment_id === null) {
            return back()->with('error', __('The default policy of a leave type cannot be deleted.'));
        }
        $model->delete();

        return back()->with('success', __('The leave policy has been deleted.'));
    }

    private function validated(bool $creating): array
    {
        $cid = $this->cid();
        $rules = [
            'is_paid' => ['required', Rule::in(HrLeavePolicy::PAID)],
            'entitlement_days_per_year' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'accrual' => ['required', Rule::in(HrLeavePolicy::ACCRUALS)],
            'paid_days' => ['nullable', 'numeric', 'min:0', 'max:366'],
            'max_days_per_request' => ['nullable', 'numeric', 'gt:0', 'max:366'],
            'max_requests_per_year' => ['nullable', 'integer', 'min:1', 'max:366'],
            'day_basis' => ['required', Rule::in(HrLeavePolicy::DAY_BASES)],
            'half_day_allowed' => ['boolean'], 'requires_attachment' => ['boolean'], 'requires_reason' => ['boolean'], 'once_in_service' => ['boolean'],
            'female_only' => ['boolean'], 'excess_from_annual' => ['boolean'], 'counts_holidays_in_delay' => ['boolean'],
            'ticket_mode' => ['required', Rule::in(HrLeavePolicy::TICKET_MODES)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
        ];
        if ($creating) {
            $rules += [
                'kind' => ['required', Rule::in(HrLeavePolicy::KINDS)],
                'grade_id' => ['nullable', 'integer', Rule::exists('hra_masters', 'id')->where('created_by', $cid)->where('type', 'grade')],
                'establishment_id' => ['nullable', 'integer', Rule::exists('hra_establishments', 'id')->where('created_by', $cid)],
                'leave_type_id' => ['nullable', 'integer', Rule::exists('leave_types', 'id')->where('created_by', $cid)],
            ];
        } else {
            $rules['leave_type_id'] = ['nullable', 'integer', Rule::exists('leave_types', 'id')->where('created_by', $cid)];
        }
        $data = request()->validate($rules);
        if (($data['accrual'] ?? 'none') !== 'none' && ($data['entitlement_days_per_year'] ?? null) === null) {
            throw ValidationException::withMessages(['entitlement_days_per_year' => __('Enter the yearly entitlement when accrual is on.')]);
        }

        return $data;
    }

    /** At most one policy per company + kind + grade + establishment (the database cannot enforce it across NULLs). */
    private function assertScope(int $cid, string $kind, ?int $grade, ?int $establishment, ?int $exceptId): void
    {
        $exists = HrLeavePolicy::forCompany($cid)->where('kind', $kind)
            ->when($grade, fn ($q) => $q->where('grade_id', $grade), fn ($q) => $q->whereNull('grade_id'))
            ->when($establishment, fn ($q) => $q->where('establishment_id', $establishment), fn ($q) => $q->whereNull('establishment_id'))
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->exists();
        if ($exists) {
            throw ValidationException::withMessages(['kind' => __('A policy for this leave type, grade and establishment already exists.')]);
        }
    }

    public static function row(HrLeavePolicy $p): array
    {
        $num = fn ($v) => $v !== null ? (float) $v : null;

        return [
            'id' => $p->id, 'kind' => $p->kind, 'leave_type_id' => $p->leave_type_id, 'leave_type_name' => $p->relationLoaded('leaveType') ? $p->leaveType?->name : ($p->leave_type_id ? LeaveType::where('id', $p->leave_type_id)->value('name') : null),
            'grade_id' => $p->grade_id, 'grade' => $p->grade_id ? ($p->relationLoaded('grade') ? $p->grade?->only(['id', 'name_en', 'name_ar']) : HrMaster::where('id', $p->grade_id)->first(['id', 'name_en', 'name_ar'])?->only(['id', 'name_en', 'name_ar'])) : null,
            'establishment_id' => $p->establishment_id,
            'establishment' => $p->establishment_id ? ($p->relationLoaded('establishment') ? $p->establishment?->only(['id', 'name_en', 'name_ar']) : DB::table('hra_establishments')->where('id', $p->establishment_id)->first(['id', 'name_en', 'name_ar'])) : null,
            'is_default' => $p->grade_id === null && $p->establishment_id === null,
            'is_paid' => $p->is_paid, 'entitlement_days_per_year' => $num($p->entitlement_days_per_year), 'accrual' => $p->accrual, 'paid_days' => $num($p->paid_days),
            'max_days_per_request' => $num($p->max_days_per_request), 'max_requests_per_year' => $p->max_requests_per_year, 'day_basis' => $p->day_basis,
            'half_day_allowed' => (bool) $p->half_day_allowed, 'requires_attachment' => (bool) $p->requires_attachment, 'requires_reason' => (bool) $p->requires_reason,
            'once_in_service' => (bool) $p->once_in_service, 'female_only' => (bool) $p->female_only, 'excess_from_annual' => (bool) $p->excess_from_annual,
            'counts_holidays_in_delay' => (bool) $p->counts_holidays_in_delay, 'ticket_mode' => $p->ticket_mode, 'notes' => $p->notes,
            'is_active' => (bool) $p->is_active, 'values_unconfirmed' => $p->entitlement_days_per_year === null,
        ];
    }
}
