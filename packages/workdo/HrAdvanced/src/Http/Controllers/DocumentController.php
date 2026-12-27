<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Http\Requests\DocumentRenewRequest;
use Workdo\HrAdvanced\Http\Requests\DocumentStoreRequest;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Employee documents (scans on the private disk, served only through the download route).
 *
 * DocumentRow: {id, employee_id, employee_no, employee_name, document_type_id, type_code, type_name_en, type_name_ar|null, has_file, can_download,
 *   number|null (masked without view-hra-sensitive-data), issue_date|null, expiry_date|null 'Y-m-d', days_to_expiry|null (negative = expired),
 *   status: valid|expiring_90|expiring_60|expiring_30|expired, version, is_current, has_file, original_name|null, supersedes_id|null, meta|null, notes|null}
 *
 * index GET hra.documents.index -> Inertia 'HrAdvanced/Documents/Index' (current documents of the whole company)
 *   props: documents: paginator {data: DocumentRow[], ...},
 *          filters: {status: ''|valid|expiring_90|expiring_60|expiring_30|expired, document_type_id, establishment_id, q, include_history: bool, per_page},
 *          counts: {valid, expiring_90, expiring_60, expiring_30, expired} (current documents, same scope), missing_count: int,
 *          options: {document_types: DocumentTypeOpt[], establishments: Opt[], statuses: string[]},
 *          permissions: {create, renew, delete, sensitive}
 *   DocumentTypeOpt: {id, code, name_en, name_ar, requires_number, is_core, alert_days, is_active}
 *   Status buckets by days to expiry: expired <0, expiring_30 0-30, expiring_60 31-60, expiring_90 61-90, valid >90 or no expiry.
 * missing GET hra.documents.missing -> 'HrAdvanced/Documents/Missing'
 *   props: rows: paginator {data: Array<{employee_id, employee_no, name, establishment|null, missing: Array<{id, code, name_en, name_ar}>}>},
 *          filters: {establishment_id, q}, options: {establishments}
 *   Lists active employees (not cancelled/transferred) with no current document of an active core type.
 * store POST hra.documents.store  multipart: employee_id, document_type_id, number?, issue_date?, expiry_date?, file? (pdf/jpg/png, max 5 MB), meta?, notes?
 *   Refused when the employee already has a current document of that type (use renew). Several doses/cards go in `meta`.
 * renew POST hra.documents.renew  multipart: expiry_date (required), number?, issue_date?, file?, meta?, notes? -> new version, old row is_current = 0
 * download GET hra.documents.download -> file (attachment). Tenant, establishment and permission checked; needs view- or manage-hra-documents
 *   AND view-hra-sensitive-data for every document type (denied otherwise). Never a public URL.
 *   DocumentRow.can_download = has_file and the user has view-hra-sensitive-data: the UI hides the link when false.
 * destroy DELETE hra.documents.destroy -> only a document with no other version.
 *
 * Rule: one current row per (employee, document type). Kept by store/renew/import inside a transaction that locks the employee row;
 * the database only enforces unique (employee, type, version).
 */
class DocumentController extends HrAdvancedController
{
    private const STATUSES = ['valid', 'expiring_90', 'expiring_60', 'expiring_30', 'expired'];

    // ------------------------------------------------------------- listing

    public function index()
    {
        if (!$this->can('view-hra-documents') && !$this->can('manage-hra-documents')) {
            return $this->denied();
        }
        $status = in_array(request('status'), self::STATUSES, true) ? request('status') : '';
        $int = fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        $history = request()->boolean('include_history');
        $filters = [
            'status' => $status,
            'document_type_id' => $int(request('document_type_id')),
            'establishment_id' => $int(request('establishment_id')),
            'q' => trim((string) request('q', '')) ?: null,
            'include_history' => $history,
            'per_page' => $this->paginationSize(),
        ];

        $query = $this->baseQuery()->when(!$history, fn ($q) => $q->where('d.is_current', true));
        $this->applyStatus($query, $status);
        if ($filters['document_type_id']) {
            $query->where('d.document_type_id', $filters['document_type_id']);
        }
        if ($filters['establishment_id']) {
            $query->where('hp.establishment_id', $filters['establishment_id']);
        }
        if ($filters['q']) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['q']) . '%';
            $query->where(fn ($q) => $q->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
        }

        $paginator = $query->orderByRaw('d.expiry_date is null')->orderBy('d.expiry_date')->orderBy('d.id')
            ->paginate($filters['per_page'])->withQueryString();
        $paginator->setCollection($paginator->getCollection()->map(fn ($r) => $this->row($r, $this->canSeeSensitive())));

        $counts = [];
        foreach (self::STATUSES as $s) {
            $counts[$s] = $this->applyStatus($this->baseQuery()->where('d.is_current', true), $s)->count();
        }

        return Inertia::render('HrAdvanced/Documents/Index', [
            'documents' => $paginator,
            'filters' => $filters,
            'counts' => $counts,
            'missing_count' => count($this->missingRows(null, null)),
            'options' => [
                'document_types' => $this->documentTypeOptions(false),
                'establishments' => $this->establishmentOptions(),
                'employees' => $this->employeesQuery()->leftJoin('users as su', 'su.id', '=', 'employees.user_id')->orderBy('employees.employee_id')->get(['employees.id', 'employees.employee_id as employee_no', 'su.name']),
                'statuses' => self::STATUSES,
            ],
            'permissions' => [
                'create' => $this->can('create-hra-documents'),
                'renew' => $this->can('edit-hra-documents'),
                'delete' => $this->can('delete-hra-documents'),
                'sensitive' => $this->canSeeSensitive(),
            ],
        ]);
    }

    public function missing()
    {
        if (!$this->can('view-hra-documents') && !$this->can('manage-hra-documents')) {
            return $this->denied();
        }
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;
        $q = trim((string) request('q', '')) ?: null;
        $all = $this->missingRows($estId, $q);
        $size = $this->paginationSize(25);
        $page = max(1, (int) request('page', 1));
        $paginator = new LengthAwarePaginator(array_slice($all, ($page - 1) * $size, $size), count($all), $size, $page, ['path' => request()->url(), 'query' => request()->query()]);

        return Inertia::render('HrAdvanced/Documents/Missing', [
            'rows' => $paginator,
            'filters' => ['establishment_id' => $estId, 'q' => $q],
            'options' => ['establishments' => $this->establishmentOptions()],
        ]);
    }

    /** @return array<int, array> employees lacking a current document of an active core type */
    private function missingRows(?int $establishmentId, ?string $search): array
    {
        $cid = $this->cid();
        $types = HrDocumentType::forCompany($cid)->where('is_core', true)->where('is_active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_ar']);
        if ($types->isEmpty()) {
            return [];
        }
        $have = DB::table('hra_documents')->where('created_by', $cid)->where('is_current', true)
            ->get(['employee_id', 'document_type_id'])->groupBy('employee_id')->map(fn ($g) => $g->pluck('document_type_id')->flip());

        $employees = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->where('e.created_by', $cid)
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', ['cancelled', 'transferred']))
            ->when($establishmentId, fn ($q) => $q->where('hp.establishment_id', $establishmentId))
            ->when($search, function ($q) use ($search) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $q->where(fn ($w) => $w->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            })
            ->orderBy('e.employee_id');
        EstablishmentScope::applyToEmployees($employees, Auth::user(), $cid, 'e');
        $employees = $employees->get(['e.id', 'e.employee_id as employee_no', 'u.name', 'es.name_en as est_en', 'es.name_ar as est_ar']);

        $rows = [];
        foreach ($employees as $emp) {
            $owned = $have[$emp->id] ?? collect();
            $missing = $types->filter(fn ($t) => !isset($owned[$t->id]))->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name_en' => $t->name_en, 'name_ar' => $t->name_ar])->values()->all();
            if ($missing) {
                $rows[] = [
                    'employee_id' => $emp->id, 'employee_no' => $emp->employee_no, 'name' => $emp->name,
                    'establishment' => $emp->est_en ? ['name_en' => $emp->est_en, 'name_ar' => $emp->est_ar] : null,
                    'missing' => $missing,
                ];
            }
        }

        return $rows;
    }

    private function baseQuery()
    {
        $cid = $this->cid();
        $query = DB::table('hra_documents as d')
            ->join('employees as e', 'e.id', '=', 'd.employee_id')
            ->join('hra_document_types as t', 't.id', '=', 'd.document_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->where('d.created_by', $cid)->where('e.created_by', $cid)
            ->select('d.*', 'e.employee_id as employee_no', 'u.name as employee_name', 't.code as type_code', 't.name_en as type_name_en', 't.name_ar as type_name_ar');
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');
        // The documents list is about current staff; people who left are kept on their own profile.
        \Workdo\HrAdvanced\Models\HrEmployeeProfile::whereCurrentStaff($query, 'e');

        return $query;
    }

    private function applyStatus($query, string $status)
    {
        $today = now()->startOfDay();
        return match ($status) {
            'expired' => $query->whereNotNull('d.expiry_date')->whereDate('d.expiry_date', '<', $today),
            'expiring_30' => $query->whereBetween('d.expiry_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()]),
            'expiring_60' => $query->whereBetween('d.expiry_date', [$today->copy()->addDays(31)->toDateString(), $today->copy()->addDays(60)->toDateString()]),
            'expiring_90' => $query->whereBetween('d.expiry_date', [$today->copy()->addDays(61)->toDateString(), $today->copy()->addDays(90)->toDateString()]),
            'valid' => $query->where(fn ($q) => $q->whereNull('d.expiry_date')->orWhereDate('d.expiry_date', '>', $today->copy()->addDays(90))),
            default => $query,
        };
    }

    /** DocumentRow from a joined query row. */
    private function row(object $r, bool $sensitive): array
    {
        $days = $r->expiry_date ? (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($r->expiry_date)->startOfDay(), false) : null;

        return [
            'id' => $r->id,
            'employee_id' => $r->employee_id,
            'employee_no' => $r->employee_no,
            'employee_name' => $r->employee_name,
            'document_type_id' => $r->document_type_id,
            'type_code' => $r->type_code,
            'type_name_en' => $r->type_name_en,
            'type_name_ar' => $r->type_name_ar,
            'number' => $sensitive ? $r->number : SensitiveDataMasker::mask($r->number),
            'issue_date' => $r->issue_date ? substr((string) $r->issue_date, 0, 10) : null,
            'expiry_date' => $r->expiry_date ? substr((string) $r->expiry_date, 0, 10) : null,
            'days_to_expiry' => $days,
            'status' => HrDocument::statusForDays($days),
            'version' => (int) $r->version,
            'is_current' => (bool) $r->is_current,
            'has_file' => !empty($r->file_path),
            'can_download' => !empty($r->file_path) && $sensitive,
            'original_name' => $r->original_name,
            'supersedes_id' => $r->supersedes_id,
            'meta' => $r->meta ? json_decode($r->meta, true) : null,
            'notes' => $r->notes,
        ];
    }

    /** All versions of an employee's documents (used by the profile page). Caller has already checked the employee is reachable. */
    public static function rowsForEmployee(int $employeeId, int $companyId, bool $sensitive): array
    {
        $self = new self();
        $rows = DB::table('hra_documents as d')
            ->join('employees as e', 'e.id', '=', 'd.employee_id')
            ->join('hra_document_types as t', 't.id', '=', 'd.document_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('d.created_by', $companyId)->where('d.employee_id', $employeeId)
            ->orderBy('t.name_en')->orderByDesc('d.version')
            ->get(['d.*', 'e.employee_id as employee_no', 'u.name as employee_name', 't.code as type_code', 't.name_en as type_name_en', 't.name_ar as type_name_ar']);

        return $rows->map(fn ($r) => $self->row($r, $sensitive))->all();
    }

    // -------------------------------------------------------------- writes

    public function store(DocumentStoreRequest $request)
    {
        if (!$this->can('create-hra-documents')) {
            return $this->denied();
        }
        $v = $request->validated();
        $employee = $this->employee($v['employee_id']);
        $type = HrDocumentType::forCompany($this->cid())->findOrFail($v['document_type_id']);

        $stored = $this->storeFile($request);
        try {
            $result = DB::transaction(function () use ($v, $employee, $type, $stored) {
                $this->lockEmployee($employee->id);
                if (HrDocument::forCompany($this->cid())->where('employee_id', $employee->id)->where('document_type_id', $type->id)->where('is_current', true)->exists()) {
                    return false;
                }
                $version = (int) HrDocument::forCompany($this->cid())->where('employee_id', $employee->id)->where('document_type_id', $type->id)->max('version') + 1;
                HrDocument::createForCompany($this->cid(), [
                    'employee_id' => $employee->id,
                    'document_type_id' => $type->id,
                    'number' => $v['number'] ?? null,
                    'issue_date' => $v['issue_date'] ?? null,
                    'expiry_date' => $v['expiry_date'] ?? null,
                    'meta' => $v['meta'] ?? null,
                    'notes' => $v['notes'] ?? null,
                    'version' => $version,
                    'is_current' => true,
                ] + $stored, Auth::id());

                return true;
            });
        } catch (\Throwable $e) {
            $this->dropFile($stored);
            throw $e;
        }
        if (!$result) {
            $this->dropFile($stored);

            return back()->with('error', __('This employee already has a current document of this type. Renew it instead.'));
        }

        return back()->with('success', __('The document has been added.'));
    }

    public function renew(DocumentRenewRequest $request, int $document)
    {
        if (!$this->can('edit-hra-documents')) {
            return $this->denied();
        }
        $old = $this->documentOrFail($document);
        $v = $request->validated();

        $stored = $this->storeFile($request);
        try {
            $result = DB::transaction(function () use ($old, $v, $stored) {
                $this->lockEmployee($old->employee_id);
                $locked = HrDocument::forCompany($this->cid())->where('id', $old->id)->lockForUpdate()->first();
                if (!$locked || !$locked->is_current) {
                    return false;
                }
                $version = (int) HrDocument::forCompany($this->cid())->where('employee_id', $locked->employee_id)
                    ->where('document_type_id', $locked->document_type_id)->max('version') + 1;
                $locked->update(['is_current' => false]);
                HrDocument::createForCompany($this->cid(), [
                    'employee_id' => $locked->employee_id,
                    'document_type_id' => $locked->document_type_id,
                    'number' => $v['number'] ?? $locked->number,
                    'issue_date' => $v['issue_date'] ?? null,
                    'expiry_date' => $v['expiry_date'],
                    'meta' => $v['meta'] ?? $locked->meta,
                    'notes' => $v['notes'] ?? null,
                    'version' => $version,
                    'is_current' => true,
                    'supersedes_id' => $locked->id,
                ] + $stored, Auth::id());

                return true;
            });
        } catch (\Throwable $e) {
            $this->dropFile($stored);
            throw $e;
        }
        if (!$result) {
            $this->dropFile($stored);

            return back()->with('error', __('Only the current version of a document can be renewed.'));
        }

        return back()->with('success', __('The document has been renewed.'));
    }

    public function download(int $document)
    {
        // Scans carry QID, passport and salary data: besides the documents permission the user needs view-hra-sensitive-data.
        if ((!$this->can('view-hra-documents') && !$this->can('manage-hra-documents')) || !$this->canSeeSensitive()) {
            return $this->denied();
        }
        $doc = $this->documentOrFail($document);
        abort_unless($doc->file_path && Storage::disk('local')->exists($doc->file_path), 404);

        // Watermarked with the user name and time; the stored scan is never changed (see scanDownload).
        return $this->scanDownload($doc->file_path, $doc->original_name, 'Document #' . $doc->id, HrDocument::class, $doc->id, $doc->employee_id);
    }

    public function destroy(int $document)
    {
        if (!$this->can('delete-hra-documents')) {
            return $this->denied();
        }
        $doc = $this->documentOrFail($document);
        $others = HrDocument::forCompany($this->cid())->where('employee_id', $doc->employee_id)->where('document_type_id', $doc->document_type_id)
            ->where('id', '!=', $doc->id)->exists();
        if ($others) {
            return back()->with('error', __('This document has other versions and cannot be deleted.'));
        }
        $path = $doc->file_path;
        $doc->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return back()->with('success', __('The document has been deleted.'));
    }

    // ------------------------------------------------------------- helpers

    private function documentOrFail(int $id): HrDocument
    {
        $doc = HrDocument::forCompany($this->cid())->findOrFail($id);
        $this->employee($doc->employee_id); // establishment scope: 404 when the employee is out of reach

        return $doc;
    }

    private function lockEmployee(int $id): void
    {
        Employee::where('id', $id)->where('created_by', $this->cid())->lockForUpdate()->firstOrFail();
    }

    /** @return array{file_path?: string, original_name?: string} */
    private function storeFile($request): array
    {
        $file = $request->file('file');
        if (!$file) {
            return [];
        }
        $path = app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->store($file, 'hr-advanced/' . $this->cid() . '/documents');

        return ['file_path' => $path, 'original_name' => $this->safeFileName($file->getClientOriginalName())];
    }

    private function dropFile(array $stored): void
    {
        if (!empty($stored['file_path'])) {
            Storage::disk('local')->delete($stored['file_path']);
        }
    }
}
