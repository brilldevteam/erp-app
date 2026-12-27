<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Workdo\HrAdvanced\Http\Requests\ImportRequest;
use Workdo\HrAdvanced\Services\Import\HrImportService;
use Workdo\HrAdvanced\Services\Import\LeaveImportService;

/**
 * Excel import (needs import-hra-data and view-hra-sensitive-data; not available to users limited to some establishments).
 *
 * index    GET  hra.import.index    -> Inertia 'HrAdvanced/Import/Index'
 *   props: limits: {max_mb: int, max_rows: int}, report: null, mode: null
 * template GET  hra.import.template -> xlsx with the recognised column titles
 * analyse  POST hra.import.analyse  multipart: file (.xlsx, max 5 MB), create_masters? (default true), include_cancelled? (default true). DRY RUN: saves nothing.
 *   include_cancelled: when the workbook has a sheet "Cancelled" (ex-staff, same columns as the Master List) its rows are imported too, as employees
 *   with sign-in off and profile status cancelled/transferred; run the exit import (ExitCaseController::import) afterwards to create their closed exit cases.
 * confirm  POST hra.import.confirm  same body. Analyses again and, only when there is no error, saves everything in one transaction.
 *   Both POSTs redirect to GET hra.import.index (the URL never stays on the POST address); the report is flashed in the session and
 *   index returns it once as props `report` and `mode` ('dry_run'|'import'). A JSON request (Accept: application/json) gets {mode, report} directly.
 *   Validation failures, unreadable files and failed imports also redirect to the import page (validation errors / `error` flash).
 *   Report: {ok: bool (no errors), committed: bool, sheet, header_row, columns: {field: "column title found"},
 *            summary: {rows (active staff), employees_new, employees_updated, ex_staff_rows, ex_staff_new, ex_staff_updated, users_new, documents, masters_new,
 *              establishments_new, departments_new, branches_new}, ex_staff_sheet?: name of the ex-staff sheet when it was read,
 *            new_masters: Array<{type, name}>,
 *            issues: Array<{sheet, row (0 = whole file), severity: error|warning, type, field|null, message}> (first 500),
 *            issues_truncated: bool, issue_counts: {error?, warning?}, error_types: {type: n}, warning_types: {type: n}}
 *   Issue types: missing_column, missing_employee_no, missing_name, duplicate_employee, unknown_master, bad_date, bad_number,
 *     invalid_value, too_many_rows, unreadable_file, user_limit (errors); salary_mismatch, unknown_superior, unmapped_passport_location,
 *     duplicate_email (warnings: a duplicate address in the file or one used by another user never blocks; the later employee gets the
 *     <employee no>@import.local placeholder login address).
 *   Throttled: analyse 10/min, confirm 5/min.
 *
 * Release 2: leave history import. Same endpoints and flow (dry run first, nothing saved, all or nothing, idempotent re-import); add the POST field
 *   import_type = 'leave' (default 'staff'). Reads the sheets On Leave, sick leave, local leave, absences, Maternity and Pilgrimage, Unpaid.
 *   Leave report: {ok, committed, type: 'leave', sheets: Array<{sheet, first_data_row, columns: {code, from, to?, days?, type?}}>,
 *            summary: {rows, leaves_new, duplicates_skipped, ledger_rows, active_now, by_sheet: {sheet: {rows, new}}, by_kind: {kind: n}},
 *            issues: Array<{sheet, row, severity, type, field|null, message}>, issue_counts, issues_truncated, error_types, warning_types}
 *   Leave issue types: unknown_employee, no_user, unknown_type, bad_date, date_order, overlap, no_policy, invalid_value, missing_column, too_many_rows,
 *     unreadable_file (errors); duplicate (warning: same employee + kind + from + to, skipped).
 *   The flashed `report.type` ('leave' or undefined/'staff') tells the page which summary to draw. create_masters is ignored for leave.
 */
class ImportController extends HrAdvancedController
{
    private function allowed(): bool
    {
        // The import writes QID and salary figures, so it needs the sensitive-data permission as well.
        return $this->can('import-hra-data') && $this->canSeeSensitive() && !$this->restricted();
    }

    public function index()
    {
        if (!$this->allowed()) {
            return $this->denied();
        }

        // The report of the last analyse/confirm is flashed here by the POST (redirect after post) and read once.
        $last = session()->pull('hra_import_report');

        return Inertia::render('HrAdvanced/Import/Index', [
            'limits' => ['max_mb' => intdiv(ImportRequest::MAX_KB, 1024), 'max_rows' => HrImportService::MAX_ROWS],
            'report' => $last['report'] ?? null,
            'mode' => $last['mode'] ?? null,
        ]);
    }

    public function analyse(ImportRequest $request, HrImportService $service, LeaveImportService $leaveService)
    {
        if (!$this->allowed()) {
            return $this->denied();
        }

        try {
            $runner = $request->input('import_type') === 'leave' ? $leaveService : $service;
            $report = $runner->run($request->file('file')->getRealPath(), $this->cid(), Auth::user(), false, $this->options($request));
        } catch (\Throwable $e) {
            Log::error('HR import analysis failed', ['exception' => get_class($e), 'company' => $this->cid()]);

            return $this->failed($request);
        }

        return $this->respond($request, $report, 'dry_run');
    }

    public function confirm(ImportRequest $request, HrImportService $service, LeaveImportService $leaveService)
    {
        if (!$this->allowed()) {
            return $this->denied();
        }
        try {
            $runner = $request->input('import_type') === 'leave' ? $leaveService : $service;
            $report = $runner->run($request->file('file')->getRealPath(), $this->cid(), Auth::user(), true, $this->options($request));
        } catch (\Throwable $e) {
            // Exception messages can contain query bindings (personal data): log the class and company only.
            Log::error('HR import failed and was rolled back', ['exception' => get_class($e), 'company' => $this->cid()]);

            return $this->failed($request);
        }

        return $this->respond($request, $report, 'import');
    }

    private function options(ImportRequest $request): array
    {
        return [
            'create_masters' => $request->has('create_masters') ? $request->boolean('create_masters') : true,
            'include_cancelled' => $request->has('include_cancelled') ? $request->boolean('include_cancelled') : true,
        ];
    }

    private function respond(ImportRequest $request, array $report, string $mode)
    {
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['mode' => $mode, 'report' => $report], 200);
        }

        return redirect()->route('hra.import.index')->with('hra_import_report', ['mode' => $mode, 'report' => $report]);
    }

    private function failed(ImportRequest $request)
    {
        $message = __('The import failed and nothing was saved.');

        return $request->expectsJson() && !$request->header('X-Inertia')
            ? response()->json(['message' => $message], 500)
            : redirect()->route('hra.import.index')->with('error', $message);
    }

    public function template()
    {
        if (!$this->allowed()) {
            return $this->denied();
        }
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Master List');
        $headers = ['Salary No.', 'Name', 'Grade', 'ID NO.', 'ID Expiry Date', 'GENDER', 'Work permit expires', 'ID PROFESSION', 'Main Job', 'Nationality',
            'Passport Location', 'Passport No.', 'Passport Validity', 'Status', 'Date of Joining', 'Place of work', 'Department', 'Basic Salary',
            'Accommodation Allowance', 'Transportation Allowance', 'Other Allowance', 'Mobile Allowance', 'DATE OF BIRTH', 'Mobile No.', 'Email'];
        $sheet->fromArray([$headers], null, 'A1');
        $sheet->getStyle('A1:' . $sheet->getHighestDataColumn() . '1')->getFont()->setBold(true);
        $tmp = tempnam(sys_get_temp_dir(), 'hra-tpl-');
        (new Xlsx($book))->save($tmp);

        return response()->download($tmp, 'hr-staff-import-template.xlsx')->deleteFileAfterSend(true);
    }
}
