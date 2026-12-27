<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Workdo\HrAdvanced\Http\Requests\LoanImportRequest;
use Workdo\HrAdvanced\Services\Import\LoanImportService;

/**
 * Import of the "Loans Record" sheet of the staff workbook (see LoanImportService for the layout and rules).
 * Needs import-hra-data, manage-hra-loans and view-hra-sensitive-data; not available to users limited to some establishments.
 *
 * analyse POST hra.loans.import (/hr-advanced/loans/import)         multipart: file (.xlsx, max 5 MB). DRY RUN: saves nothing. Throttled 10/min.
 * confirm POST hra.loans.import.confirm (/hr-advanced/loans/import/confirm)  same body. Analyses again and, only when there is no error, saves
 *   everything in one transaction. Throttled 5/min.
 *   Both redirect to hra.loans.index; the report is flashed and the index returns it once as props `import_report` and `import_mode`
 *   ('dry_run'|'import'). A JSON request (Accept: application/json) gets {mode, report} directly.
 *   Report: {ok: bool (no errors), committed: bool, type: 'loans', sheets: Array<{sheet, first_data_row, columns: {code, amount, date?, balance?}, month_columns: int}>,
 *            summary: {rows, loans_new, duplicates_skipped, instalments, paid_instalments, paid_total, open_loans, open_balance, approved_total},
 *            issues: Array<{sheet, row, severity: error|warning, type, field|null, message}> (first 500), issues_truncated, issue_counts: {error?, warning?},
 *            error_types: {type: n}, warning_types: {type: n}}
 *   Issue types: unreadable_file, missing_column, too_many_rows, unknown_employee, invalid_value, bad_date, no_instalments, overpaid,
 *     balance_mismatch (errors); duplicate, stale_balance (warnings).
 */
class LoanImportController extends HrAdvancedController
{
    private function allowed(): bool
    {
        return $this->can('import-hra-data') && $this->can('manage-hra-loans') && $this->canSeeSensitive() && !$this->restricted();
    }

    public function analyse(LoanImportRequest $request, LoanImportService $service)
    {
        return $this->handle($request, $service, false);
    }

    public function confirm(LoanImportRequest $request, LoanImportService $service)
    {
        return $this->handle($request, $service, true);
    }

    private function handle(LoanImportRequest $request, LoanImportService $service, bool $commit)
    {
        if (!$this->allowed()) {
            return $this->denied();
        }
        try {
            $report = $service->run($request->file('file')->getRealPath(), $this->cid(), Auth::user(), $commit);
        } catch (\Throwable $e) {
            // Exception messages can contain query bindings (personal data): log the class and company only.
            Log::error('HR loan import failed' . ($commit ? ' and was rolled back' : ''), ['exception' => get_class($e), 'company' => $this->cid()]);
            $message = __('The import failed and nothing was saved.');

            return $request->expectsJson() && !$request->header('X-Inertia')
                ? response()->json(['message' => $message], 500)
                : redirect()->route('hra.loans.index')->with('error', $message);
        }
        $mode = $commit ? 'import' : 'dry_run';
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['mode' => $mode, 'report' => $report], 200);
        }

        return redirect()->route('hra.loans.index')->with('hra_loan_import_report', ['mode' => $mode, 'report' => $report]);
    }
}
