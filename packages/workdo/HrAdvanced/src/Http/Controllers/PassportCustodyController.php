<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\PassportMovementRequest;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Passport custody. Current location = latest movement (moved_at, then id); its `holder` says who has the passport after it.
 * "in" movements must have holder hr_safe, "out" movements any other holder. Needs manage-hra-passport-custody.
 *
 * PassportMovementRow: {id, employee_id, document_id|null, action: out|in, holder: employee|hr_safe|pro|embassy|sponsor|other,
 *                       moved_at 'Y-m-d H:i', handled_by|null, handled_by_name|null, reason|null, notes|null}
 *
 * index GET hra.passport.index -> Inertia 'HrAdvanced/Passport/Index' ("who holds which passport")
 *   props: rows: paginator {data: Array<{employee_id, employee_no, name, establishment|null, holder|null (null = never recorded),
 *            action|null, moved_at|null, passport_expiry|null}>, ...},
 *          filters: {holder: ''|<holder>|unknown|not_in_safe, establishment_id, q, per_page},
 *          options: {holders: string[], establishments: Opt[]}, permissions: {record: bool}
 * history GET hra.passport.history ({employee}) -> 'HrAdvanced/Passport/History'
 *   props: employee: {id, employee_no, name}, current: PassportMovementRow|null, movements: PassportMovementRow[],
 *          passport_documents: Array<{id, number (masked), expiry_date|null, is_current, version}>, options: {holders}, permissions: {record}
 * store POST hra.passport.store  body: employee_id, action (out|in), holder, moved_at? (default now), document_id? (that employee's document), reason?, notes?
 */
class PassportCustodyController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hra-passport-custody')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $holder = request('holder');
        $holder = in_array($holder, [...HrPassportMovement::HOLDERS, 'unknown', 'not_in_safe'], true) ? $holder : '';
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;
        $q = trim((string) request('q', '')) ?: null;
        $passportType = HrDocumentType::forCompany($cid)->where('code', 'passport')->value('id');

        $query = $this->latestQuery()
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->leftJoin('hra_documents as pd', function ($join) use ($passportType, $cid) {
                $join->on('pd.employee_id', '=', 'e.id')->where('pd.is_current', '=', 1)->where('pd.created_by', '=', $cid)
                    ->where('pd.document_type_id', '=', $passportType ?: 0);
            })
            ->when($holder === 'unknown', fn ($w) => $w->whereNull('m.id'))
            ->when($holder === 'not_in_safe', fn ($w) => $w->whereNotNull('m.id')->where('m.holder', '!=', 'hr_safe'))
            ->when(in_array($holder, HrPassportMovement::HOLDERS, true), fn ($w) => $w->where('m.holder', $holder))
            ->when($estId, fn ($w) => $w->where('hp.establishment_id', $estId))
            ->when($q, function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            })
            ->orderBy('e.employee_id')
            ->select('e.id as employee_id', 'e.employee_id as employee_no', 'u.name', 'es.name_en as est_en', 'es.name_ar as est_ar',
                'm.holder', 'm.action', 'm.moved_at', 'pd.expiry_date as passport_expiry');

        $rows = $query->paginate($this->paginationSize())->withQueryString();
        $rows->setCollection($rows->getCollection()->map(fn ($r) => [
            'employee_id' => $r->employee_id,
            'employee_no' => $r->employee_no,
            'name' => $r->name,
            'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null,
            'holder' => $r->holder,
            'action' => $r->action,
            'moved_at' => $r->moved_at ? substr((string) $r->moved_at, 0, 16) : null,
            'passport_expiry' => $r->passport_expiry ? substr((string) $r->passport_expiry, 0, 10) : null,
        ]));

        return Inertia::render('HrAdvanced/Passport/Index', [
            'rows' => $rows,
            'filters' => ['holder' => $holder, 'establishment_id' => $estId, 'q' => $q, 'per_page' => $this->paginationSize()],
            'options' => ['holders' => HrPassportMovement::HOLDERS, 'establishments' => $this->establishmentOptions()],
            'permissions' => ['record' => true],
        ]);
    }

    /** Employees of the company (scope applied) joined with their latest movement as `m` (null when none). */
    public function latestQuery()
    {
        $cid = $this->cid();
        $query = DB::table('employees as e')
            ->leftJoin('hra_passport_movements as m', function ($join) use ($cid) {
                $join->on('m.employee_id', '=', 'e.id')->where('m.created_by', '=', $cid)
                    ->whereRaw('m.id = (select m2.id from hra_passport_movements m2 where m2.employee_id = e.id and m2.created_by = ? order by m2.moved_at desc, m2.id desc limit 1)', [$cid]);
            })
            ->where('e.created_by', $cid);
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');
        // People who left are not current staff (their passport custody is closed with the exit).
        \Workdo\HrAdvanced\Models\HrEmployeeProfile::whereCurrentStaff($query, 'e');

        return $query;
    }

    public function history(int $employee)
    {
        if (!$this->can('manage-hra-passport-custody')) {
            return $this->denied();
        }
        $model = $this->employee($employee);
        $model->load('user:id,name');
        $movements = HrPassportMovement::forCompany($this->cid())->where('employee_id', $model->id)->orderByDesc('moved_at')->orderByDesc('id')->limit(200)->get();
        $passportType = HrDocumentType::forCompany($this->cid())->where('code', 'passport')->value('id');
        $sensitive = $this->canSeeSensitive();

        return Inertia::render('HrAdvanced/Passport/History', [
            'employee' => ['id' => $model->id, 'employee_no' => $model->employee_id, 'name' => $model->user?->name],
            'current' => $movements->first() ? self::row($movements->first()) : null,
            'movements' => $movements->map(fn ($m) => self::row($m))->values(),
            'passport_documents' => HrDocument::forCompany($this->cid())->where('employee_id', $model->id)->where('document_type_id', $passportType ?: 0)
                ->orderByDesc('version')->get()->map(fn (HrDocument $d) => [
                    'id' => $d->id,
                    'number' => $sensitive ? $d->number : SensitiveDataMasker::mask($d->number),
                    'expiry_date' => $d->expiry_date?->format('Y-m-d'),
                    'is_current' => (bool) $d->is_current,
                    'version' => $d->version,
                ]),
            'options' => ['holders' => HrPassportMovement::HOLDERS],
            'permissions' => ['record' => true],
        ]);
    }

    public function store(PassportMovementRequest $request)
    {
        if (!$this->can('manage-hra-passport-custody')) {
            return $this->denied();
        }
        $v = $request->validated();
        $employee = $this->employee($v['employee_id']);
        HrPassportMovement::createForCompany($this->cid(), [
            'employee_id' => $employee->id,
            'document_id' => $v['document_id'] ?? null,
            'action' => $v['action'],
            'holder' => $v['holder'],
            'moved_at' => $v['moved_at'] ?? now(),
            'handled_by' => Auth::id(),
            'reason' => $v['reason'] ?? null,
            'notes' => $v['notes'] ?? null,
        ], Auth::id());

        return back()->with('success', __('The passport movement has been recorded.'));
    }

    private static array $userNames = [];

    public static function row(HrPassportMovement $m): array
    {
        if ($m->handled_by && !array_key_exists($m->handled_by, self::$userNames)) {
            self::$userNames[$m->handled_by] = DB::table('users')->where('id', $m->handled_by)->value('name');
        }

        return [
            'id' => $m->id,
            'employee_id' => $m->employee_id,
            'document_id' => $m->document_id,
            'action' => $m->action,
            'holder' => $m->holder,
            'moved_at' => $m->moved_at?->format('Y-m-d H:i'),
            'handled_by' => $m->handled_by,
            'handled_by_name' => $m->handled_by ? (self::$userNames[$m->handled_by] ?? null) : null,
            'reason' => $m->reason,
            'notes' => $m->notes,
        ];
    }
}
