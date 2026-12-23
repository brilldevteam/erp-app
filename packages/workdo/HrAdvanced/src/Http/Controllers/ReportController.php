<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\ReportRequest;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Reports\HrReport;
use Workdo\HrAdvanced\Services\Reports\ReportExporter;
use Workdo\HrAdvanced\Services\Reports\ReportFilters;
use Workdo\HrAdvanced\Services\Reports\ReportRegistry;

/**
 * Standard HR reports. Needs view-hra-reports AND the data permission of the report (see `permission`). Every figure is limited to the company and the
 * user's establishments; money columns, totals and charts are masked/hidden without view-hra-sensitive-data (`masked: true`).
 *
 * ReportMeta: {key, title, title_ar, permission, filters: string[] (filter keys the report uses), has_range: bool, default_range: {from, to}|null}
 *   keys: headcount, joiners_leavers, leave_taken, loans, salary_cost, document_renewals, exits, employee_lookup
 *   filter keys: establishment_id, work_location_id, department_id, nationality_id, grade_id (employee filters), date_from, date_to (YYYY-MM-DD, at most 60 months),
 *                q + employee_id (employee_lookup only)
 *
 * index GET hra.reports.index (/hr-advanced/reports) -> Inertia 'HrAdvanced/Reports/Index'
 *   props: reports: ReportMeta[] (only the reports this user may open), permissions: {export: bool}
 * show  GET hra.reports.show (/hr-advanced/reports/{report}) -> Inertia 'HrAdvanced/Reports/Show'   ({report} = key; unknown or not allowed -> 404/back with error)
 *   query: the filter keys above
 *   props: report: ReportMeta, reports: ReportMeta[] (for the switcher),
 *          filters: {establishment_id, work_location_id, department_id, nationality_id, grade_id, date_from, date_to, q, employee_id} (normalised, null = not set),
 *          result: {columns: Array<{key, label, type: text|number|money}>, rows: Array<Record<columnKey, scalar|null>>, totals?: Record<columnKey, scalar|null>,
 *                   chart?: {type: bar|line, series: Array<{name, points: Array<{label, value}>}>} (absent when masked), masked?: bool,
 *                   employee_lookup only: matches: Array<{employee_id, employee_no, name}> (up to 10), profile: null | {employee_id, summary: Record<label, value>,
 *                   documents: Array<{code, name_en, name_ar, number (masked), expiry_date, status}>, leave: {annual_balance}, loan_balance (masked), exit_case: null|{id, exit_type, status,
 *                   last_working_day}, link: {route: "hra.employees.show", params: {employee}}}},
 *          masked: bool (the user cannot see money / identity numbers),
 *          options: {establishments: Opt[], work_locations: Opt[], nationalities: Opt[], grades: Opt[], departments: Array<{id, name}>} (Opt = {id, name_en, name_ar}),
 *          permissions: {export: bool (export-hra-reports), sensitive: bool}
 * export GET hra.reports.export (/hr-advanced/reports/{report}/export?format=csv|xlsx|pdf + the same filters) -> file download. Needs export-hra-reports; throttled
 *   10/min; audited (hra_export in the audit log). CSV is UTF-8 with BOM; PDF is A4 landscape with an English and Arabic title, company name and generated date.
 *   The file holds the same columns and rows as the screen (with the totals row), money masked exactly like on screen.
 */
class ReportController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('view-hra-reports')) {
            return $this->denied();
        }

        return Inertia::render('HrAdvanced/Reports/Index', [
            'reports' => $this->metas(),
            'permissions' => ['export' => $this->can('export-hra-reports')],
        ]);
    }

    public function show(ReportRequest $request, string $report)
    {
        $found = $this->resolve($report);
        if ($found instanceof \Illuminate\Http\RedirectResponse) {
            return $found;
        }
        $filters = ReportFilters::normalise($request->validated(), $found->filters(), $found->defaultRange());
        $result = $found->run($this->cid(), Auth::user(), $filters);

        $masters = $this->masterOptions(['work_location', 'nationality', 'grade']);

        return Inertia::render('HrAdvanced/Reports/Show', [
            'report' => $this->meta($found),
            'reports' => $this->metas(),
            'filters' => $filters,
            'result' => $result,
            'masked' => !$this->canSeeSensitive(),
            'options' => [
                'establishments' => $this->establishmentOptions(),
                'work_locations' => $masters['work_location'],
                'nationalities' => $masters['nationality'],
                'grades' => $masters['grade'],
                'departments' => DB::table('departments')->where('created_by', $this->cid())->orderBy('department_name')->get(['id', 'department_name as name'])->all(),
            ],
            'permissions' => ['export' => $this->can('export-hra-reports'), 'sensitive' => $this->canSeeSensitive()],
        ]);
    }

    public function export(ReportRequest $request, string $report, ReportExporter $exporter)
    {
        if (!$this->can('export-hra-reports')) {
            return $this->denied();
        }
        $found = $this->resolve($report);
        if ($found instanceof \Illuminate\Http\RedirectResponse) {
            return $found;
        }
        $format = in_array($request->query('format'), ['csv', 'xlsx', 'pdf'], true) ? $request->query('format') : 'csv';
        $filters = ReportFilters::normalise($request->validated(), $found->filters(), $found->defaultRange());
        $result = $found->run($this->cid(), Auth::user(), $filters);

        AuditLogger::record('hra_export', 0, $this->cid(), null, ['export' => [null, $found->key() . ' ' . $format . ', ' . count($result['rows']) . ' rows' . ($this->canSeeSensitive() ? '' : ' (masked)')]]);

        $name = 'hr-' . str_replace('_', '-', $found->key()) . '-' . now()->format('Ymd-His');

        return match ($format) {
            'xlsx' => $exporter->xlsx($result, $name),
            'pdf' => $exporter->pdf($found, $result, $this->cid(), $filters, $name),
            default => $exporter->csv($result, $name),
        };
    }

    /** The report for this key if this user may open it; otherwise a redirect back (permission) or 404 (unknown key). */
    private function resolve(string $key): HrReport|\Illuminate\Http\RedirectResponse
    {
        abort_unless(ReportRegistry::find($key), 404);
        $allowed = ReportRegistry::allowedFor(Auth::user());
        if (!isset($allowed[$key])) {
            return $this->denied();
        }

        return $allowed[$key];
    }

    private function metas(): array
    {
        return array_values(array_map(fn (HrReport $r) => $this->meta($r), ReportRegistry::allowedFor(Auth::user())));
    }

    private function meta(HrReport $r): array
    {
        $range = $r->defaultRange();

        return [
            'key' => $r->key(), 'title' => $r->title(), 'title_ar' => $r->titleAr(), 'permission' => $r->permission(), 'filters' => $r->filters(),
            'has_range' => $range !== null, 'default_range' => $range,
        ];
    }
}
