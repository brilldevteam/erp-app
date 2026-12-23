<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;

/**
 * Leave balances: the one ledger (opening, accrued, taken, adjusted, closing per employee, leave kind and year).
 * Ledger rows are append-only; corrections are new rows. Days are signed (credits +, taken -). The running balance is computed on read.
 * Viewing needs view-hra-leave-ledger; adjust, opening and accrual need adjust-hra-leave-ledger.
 *
 * BalanceSummary: {opening, accrued, taken (negative), adjusted, closing}
 *
 * index GET hra.leave.balances.index -> Inertia 'HrAdvanced/Leave/Balances/Index'
 *   props: rows: paginator<{employee_id, employee_no, name, establishment|null, annual: BalanceSummary, annual_entitlement|null (policy, null = not set)}>,
 *          filters: {year, establishment_id, q, per_page}, options: {establishments: Opt[], years: int[]},
 *          policy_unconfirmed: bool (the company's annual policy has no entitlement yet), permissions: {adjust: bool}
 * show GET hra.leave.balances.show ({employee}) -> 'HrAdvanced/Leave/Balances/Show'
 *   props: employee: {id, employee_no, name, establishment|null}, year: int,
 *          buckets: Array<{kind, summary: BalanceSummary, entitlement|null, accrual, available|null, policy_unconfirmed: bool}> (all 10 kinds),
 *          ledger: paginator<{id, bucket, entry_type: opening|accrual|taken|adjustment|reversal, source, days (signed), balance_after, effective_date,
 *                  leave_id|null, reason|null, is_imported, entered_by_name|null, created_at}> (filters: bucket, year; oldest first),
 *          filters: {bucket, year, per_page}, options: {kinds, years: int[]}, permissions: {adjust: bool}
 * adjust POST hra.leave.balances.adjust ({employee}) needs adjust-hra-leave-ledger. body: bucket (kind), year, entry_type (opening|adjustment),
 *   days (signed number, not 0), reason (required). Opening: once per employee, kind and year (use adjustment afterwards).
 * accrual POST hra.leave.balances.accrual needs adjust-hra-leave-ledger. body: mode (accrual|carry_forward), year, month? (1-12; needed for monthly accrual),
 *   buckets? (carry_forward only, default ['annual']). Idempotent. Redirects back with flash success summarising the counts.
 */
class LeaveBalanceController extends HrAdvancedController
{
    public function __construct(private LeaveBalanceService $balances, private LeavePolicyResolver $policies)
    {
    }

    public function index()
    {
        if (!$this->can('view-hra-leave-ledger')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $year = $this->year();
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;
        $q = trim((string) request('q', '')) ?: null;
        $this->policies->ensureDefaults($cid);
        $allPolicies = $this->policies->all($cid);

        $query = $this->employeesQuery()->leftJoin('users as u', 'u.id', '=', 'employees.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'employees.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->when($estId, fn ($w) => $w->where('hp.establishment_id', $estId))
            ->when($q, function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('employees.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            })
            ->orderBy('employees.employee_id')
            ->select('employees.id as employee_id', 'employees.employee_id as employee_no', 'u.name', 'es.name_en as est_en', 'es.name_ar as est_ar', 'hp.grade_id', 'hp.establishment_id');
        $rows = $query->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(function ($r) use ($cid, $year, $allPolicies) {
            $policy = LeavePolicyResolver::pick($allPolicies, 'annual', $r->grade_id, $r->establishment_id);

            return [
                'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->name,
                'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null,
                'annual' => $this->balances->summary($cid, (int) $r->employee_id, 'annual', $year),
                'annual_entitlement' => $policy && $policy->entitlement_days_per_year !== null ? (float) $policy->entitlement_days_per_year : null,
            ];
        }));

        return Inertia::render('HrAdvanced/Leave/Balances/Index', [
            'rows' => $rows,
            'filters' => ['year' => $year, 'establishment_id' => $estId, 'q' => $q, 'per_page' => $this->paginationSize()],
            'options' => ['establishments' => $this->establishmentOptions(), 'years' => $this->years($cid)],
            'policy_unconfirmed' => (bool) $allPolicies->first(fn ($p) => $p->kind === 'annual' && $p->grade_id === null && $p->establishment_id === null)?->values_unconfirmed,
            'permissions' => ['adjust' => $this->can('adjust-hra-leave-ledger')],
        ]);
    }

    public function show(int $employee)
    {
        if (!$this->can('view-hra-leave-ledger')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $model = $this->employee($employee);
        $model->load('user:id,name');
        $year = $this->year();
        $bucket = in_array(request('bucket'), HrLeavePolicy::KINDS, true) ? request('bucket') : '';
        $this->policies->ensureDefaults($cid);
        $profile = DB::table('hra_employee_profiles as hp')->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('hp.employee_id', $model->id)->where('hp.created_by', $cid)->first(['es.name_en', 'es.name_ar']);

        $buckets = [];
        foreach (HrLeavePolicy::KINDS as $kind) {
            $policy = $this->policies->forEmployee($cid, $model->id, $kind);
            $buckets[] = [
                'kind' => $kind, 'summary' => $this->balances->summary($cid, $model->id, $kind, $year),
                'entitlement' => $policy && $policy->entitlement_days_per_year !== null ? (float) $policy->entitlement_days_per_year : null,
                'accrual' => $policy?->accrual ?? 'none',
                'available' => $kind === 'undertime' ? null : $this->balances->available($cid, $model->id, $policy, $kind, $year),
                'policy_unconfirmed' => !$policy || $policy->entitlement_days_per_year === null,
            ];
        }

        // Running balance per bucket and year = sum of the rows up to and including this one (date, then id).
        $ledger = HrLeaveLedger::query()->from('hra_leave_ledger as l')->where('l.created_by', $cid)->where('l.employee_id', $model->id)->where('l.year', $year)
            ->when($bucket, fn ($q) => $q->where('l.bucket', $bucket))
            ->selectRaw('l.*, (select coalesce(sum(l2.days), 0) from hra_leave_ledger l2 where l2.employee_id = l.employee_id and l2.created_by = l.created_by and l2.bucket = l.bucket and l2.year = l.year and (l2.effective_date < l.effective_date or (l2.effective_date = l.effective_date and l2.id <= l.id))) as balance_after')
            ->orderBy('l.effective_date')->orderBy('l.id')
            ->paginate($this->paginationSize(50))->withQueryString();
        $names = DB::table('users')->whereIn('id', $ledger->getCollection()->pluck('entered_by')->filter()->unique())->pluck('name', 'id');
        $ledger->setCollection($ledger->getCollection()->map(fn ($r) => [
            'id' => $r->id, 'bucket' => $r->bucket, 'entry_type' => $r->entry_type, 'source' => $r->source, 'days' => (float) $r->days,
            'balance_after' => round((float) $r->balance_after, 2), 'effective_date' => substr((string) $r->effective_date, 0, 10), 'leave_id' => $r->leave_application_id,
            'reason' => $r->reason, 'is_imported' => (bool) $r->is_imported, 'entered_by_name' => $names[$r->entered_by] ?? null, 'created_at' => substr((string) $r->created_at, 0, 19),
        ]));

        return Inertia::render('HrAdvanced/Leave/Balances/Show', [
            'employee' => ['id' => $model->id, 'employee_no' => $model->employee_id, 'name' => $model->user?->name, 'establishment' => $profile ? ['name_en' => $profile->name_en, 'name_ar' => $profile->name_ar] : null],
            'year' => $year,
            'buckets' => $buckets,
            'ledger' => $ledger,
            'filters' => ['bucket' => $bucket, 'year' => $year, 'per_page' => $this->paginationSize(50)],
            'options' => ['kinds' => HrLeavePolicy::KINDS, 'years' => $this->years($cid)],
            'permissions' => ['adjust' => $this->can('adjust-hra-leave-ledger')],
        ]);
    }

    public function adjust(int $employee)
    {
        if (!$this->can('adjust-hra-leave-ledger')) {
            return $this->denied();
        }
        $model = $this->employee($employee);
        $data = request()->validate([
            'bucket' => ['required', Rule::in(HrLeavePolicy::KINDS)],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'entry_type' => ['required', Rule::in(['opening', 'adjustment'])],
            'days' => ['required', 'numeric', 'between:-366,366'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $this->balances->credit($this->cid(), $model, $data['bucket'], (int) $data['year'], $data['entry_type'], (float) $data['days'], $data['reason'], Auth::id());

        return back()->with('success', __('The balance entry has been saved.'));
    }

    public function accrual()
    {
        if (!$this->can('adjust-hra-leave-ledger')) {
            return $this->denied();
        }
        // Accrual and carry-forward write for every employee, so they are not available to establishment-restricted users.
        if ($this->restricted()) {
            return $this->denied();
        }
        $data = request()->validate([
            'mode' => ['required', Rule::in(['accrual', 'carry_forward'])],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'buckets' => ['nullable', 'array'],
            'buckets.*' => [Rule::in(HrLeavePolicy::KINDS)],
        ]);
        $cid = $this->cid();
        if ($data['mode'] === 'accrual') {
            $result = $this->balances->runAccrual($cid, (int) $data['year'], isset($data['month']) ? (int) $data['month'] : null, Auth::id());
            $message = __(':created accrual entries created, :skipped already existed.', ['created' => $result['created'], 'skipped' => $result['skipped']]);
        } else {
            $result = $this->balances->carryForward($cid, (int) $data['year'], $data['buckets'] ?? ['annual'], Auth::id());
            $message = __(':created opening balances created, :skipped already existed.', ['created' => $result['created'], 'skipped' => $result['skipped']]);
        }

        return back()->with('success', $message);
    }

    private function year(): int
    {
        $year = (int) request('year', now()->year);

        return $year >= 2000 && $year <= 2100 ? $year : (int) now()->year;
    }

    /** Years that have ledger rows, plus this year. */
    private function years(int $cid): array
    {
        $years = HrLeaveLedger::forCompany($cid)->distinct()->pluck('year')->map(fn ($y) => (int) $y)->push((int) now()->year)->unique()->sortDesc()->values()->all();

        return $years;
    }
}
