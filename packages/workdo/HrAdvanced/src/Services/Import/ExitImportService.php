<?php

namespace Workdo\HrAdvanced\Services\Import;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Services\Exit\ExitEventLogger;

/**
 * Import of the ex-staff list (sheet "Cancelled" of the staff workbook) as CLOSED exit cases.
 * The employees must already exist: run the staff import first (HrImportService reads the Cancelled sheet too, by default, and creates the
 * ex-staff as employees with the right profile status); each row here is matched by employee number (Salary No.).
 *
 * Same rules as the other imports: run($commit = false) is the DRY RUN (nothing saved); run(true) analyses again and, only when there is no
 * error, saves everything in one transaction. Re-importing is safe (an employee that already has a closed case with the same last working
 * day is skipped with a warning).
 *
 * Status text -> what is saved (spellings are matched after lower-casing and removing punctuation; anything else is an error `unknown_status`):
 *   cancelled | canceled | canceld | cancel            -> final_status cancelled, exit type resignation when the note says "resigned", else termination (warning)
 *   change sponsor | change sponser | change to our sponsor / sponser | transferred
 *                                                       -> final_status transferred, residence outcome change_employer, exit type resignation (warning)
 *   runaway | run away | absconded                      -> final_status cancelled, exit type absconded
 * Last working day: "Last working day dd/mm/yyyy" in the Notes column, else the Exit Permission date. Missing = error `bad_date`.
 * Saved: closed exit case, profile status cancelled / transferred, sign-in disabled. NOT saved: settlement, payroll items, forms, tasks.
 * Issue types: unreadable_file, missing_column, too_many_rows, unknown_employee, unknown_status, bad_date (errors);
 *   duplicate, exit_type_assumed, open_case (warnings: open_case rows are skipped).
 */
class ExitImportService
{
    public const MAX_ROWS = 5000;
    public const MAX_REPORTED_ISSUES = 500;
    private const MAX_COLUMN = 30;
    private const MAX_UNCOMPRESSED_BYTES = 52428800;
    private const MAX_ZIP_ENTRIES = 300;

    private const CODE_TITLES = ['salary no', 'employee no', 'employee number', 'employee id', 'emp no', 'staff no', 'code'];
    private const STATUS_TITLES = ['status'];
    private const NOTES_TITLES = ['notes', 'note', 'remarks'];
    private const PERMISSION_TITLES = ['exit permission'];

    /** normalised status text => [final_status, exit type|null, residence outcome|null] */
    private const STATUS_MAP = [
        'cancelled' => ['cancelled', null, null], 'canceled' => ['cancelled', null, null], 'canceld' => ['cancelled', null, null], 'cancel' => ['cancelled', null, null],
        'cancellation' => ['cancelled', null, null],
        'change sponsor' => ['transferred', 'resignation', 'change_employer'], 'change sponser' => ['transferred', 'resignation', 'change_employer'],
        'change to our sponsor' => ['transferred', 'resignation', 'change_employer'], 'change to our sponser' => ['transferred', 'resignation', 'change_employer'],
        'transferred' => ['transferred', 'resignation', 'change_employer'],
        'runaway' => ['cancelled', 'absconded', null], 'run away' => ['cancelled', 'absconded', null], 'absconded' => ['cancelled', 'absconded', null],
    ];

    /** The normalised status spellings => [final_status, exit type|null, residence outcome|null]. Shared with HrImportService. */
    public static function statusMap(): array
    {
        return self::STATUS_MAP;
    }

    /** Profile status ('cancelled' | 'transferred') for a status text of the Cancelled sheet, or null when the spelling is unknown. */
    public static function finalStatus(string $text): ?string
    {
        return self::STATUS_MAP[self::normaliseStatus($text)][0] ?? null;
    }

    private static function normaliseStatus(string $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(trim($text))));
    }

    private array $issues = [];
    private array $issueCounts = [];

    public function run(string $path, int $companyId, ?User $actor, bool $commit, array $options = []): array
    {
        $this->issues = [];
        $this->issueCounts = [];
        $report = ['ok' => false, 'committed' => false, 'type' => 'exit', 'sheets' => [], 'summary' => [], 'issues' => [], 'issue_counts' => [], 'issues_truncated' => false];

        try {
            $grid = $this->readSheet($path);
        } catch (\Throwable $e) {
            $this->issue(0, 'error', 'unreadable_file', null, __('The file could not be read as an Excel workbook.'));

            return $this->finish($report);
        }
        if ($grid === null) {
            return $this->finish($report);
        }
        $plan = $this->buildPlan($grid, $companyId, $report);
        $report['summary'] = $plan['summary'];
        if ($commit && ($this->issueCounts['error'] ?? 0) === 0) {
            DB::transaction(fn () => $this->apply($plan['items'], $companyId, $actor));
            $report['committed'] = true;
        }

        return $this->finish($report);
    }

    private function finish(array $report): array
    {
        $report['ok'] = ($this->issueCounts['error'] ?? 0) === 0;
        $report['issue_counts'] = $this->issueCounts;
        $report['issues_truncated'] = count($this->issues) > self::MAX_REPORTED_ISSUES;
        $report['issues'] = array_slice($this->issues, 0, self::MAX_REPORTED_ISSUES);
        $report['error_types'] = collect($this->issues)->where('severity', 'error')->countBy('type')->all();
        $report['warning_types'] = collect($this->issues)->where('severity', 'warning')->countBy('type')->all();

        return $report;
    }

    private function issue(int $row, string $severity, string $type, ?string $field, string $message): void
    {
        $this->issues[] = ['sheet' => 'Cancelled', 'row' => $row, 'severity' => $severity, 'type' => $type, 'field' => $field, 'message' => $message];
        $this->issueCounts[$severity] = ($this->issueCounts[$severity] ?? 0) + 1;
    }

    private function readSheet(string $path): ?array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('not a zip');
        }
        $total = $zip->numFiles > self::MAX_ZIP_ENTRIES ? PHP_INT_MAX : 0;
        for ($i = 0; $total !== PHP_INT_MAX && $i < $zip->numFiles; $i++) {
            $total += (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        $zip->close();
        if ($total > self::MAX_UNCOMPRESSED_BYTES) {
            $this->issue(0, 'error', 'unreadable_file', null, __('The workbook is too large to import.'));

            return null;
        }
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $name = null;
        foreach ($reader->listWorksheetNames($path) as $candidate) {
            if ($this->norm($candidate) === 'cancelled') {
                $name = $candidate;
            }
        }
        if ($name === null) {
            $this->issue(0, 'error', 'missing_column', null, __('The sheet "Cancelled" was not found in the workbook.'));

            return null;
        }
        $reader->setLoadSheetsOnly([$name]);
        $reader->setReadFilter(new class (self::MAX_ROWS + 20, self::MAX_COLUMN) implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
            public function __construct(private int $maxRow, private int $maxColumn)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow + 1 && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= $this->maxColumn;
            }
        });
        $book = $reader->load($path);
        $sheet = $book->getSheetByName($name);
        $grid = $sheet->toArray(null, false, false, false);
        $book->disconnectWorksheets();
        if (count($grid) > self::MAX_ROWS + 20) {
            $this->issue(0, 'error', 'too_many_rows', null, __('The sheet has more than :max rows.', ['max' => self::MAX_ROWS]));

            return null;
        }

        return $grid;
    }

    private function norm(mixed $text): string
    {
        return self::normaliseStatus((string) $text);
    }

    private function str(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if (is_numeric($v)) {
                return ((float) $v) > 20000 && ((float) $v) < 80000 ? Carbon::instance(XlDate::excelToDateTimeObject((float) $v))->toDateString() : null;
            }

            return Carbon::parse((string) $v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{0: int, 1: array<string,int>}|null first data row index and the column indexes */
    private function locate(array $grid): ?array
    {
        foreach (array_slice($grid, 0, 15, true) as $r => $row) {
            $titles = [];
            foreach ($row as $c => $value) {
                $titles[$this->norm($value)] ??= $c;
            }
            $pick = fn (array $names) => collect($names)->map(fn ($n) => $titles[$n] ?? null)->first(fn ($v) => $v !== null);
            $code = $pick(self::CODE_TITLES);
            $status = $pick(self::STATUS_TITLES);
            if ($code !== null && $status !== null) {
                // The next rows may hold Arabic titles; data starts at the first row with something in the code column below the headers.
                return [$r + 1, ['code' => $code, 'status' => $status, 'notes' => $pick(self::NOTES_TITLES), 'permission' => $pick(self::PERMISSION_TITLES)]];
            }
        }
        $this->issue(0, 'error', 'missing_column', null, __('The header row with "Salary No." and "Status" was not found on the sheet "Cancelled".'));

        return null;
    }

    private function buildPlan(array $grid, int $cid, array &$report): array
    {
        $located = $this->locate($grid);
        $summary = ['rows' => 0, 'cases_new' => 0, 'duplicates_skipped' => 0, 'by_final_status' => [], 'by_exit_type' => []];
        if ($located === null) {
            return ['items' => [], 'summary' => $summary];
        }
        [$start, $col] = $located;
        $report['sheets'][] = ['sheet' => 'Cancelled', 'first_data_row' => $start + 1, 'columns' => $col];

        $employees = [];
        foreach (Employee::where('created_by', $cid)->get(['id', 'employee_id', 'user_id']) as $e) {
            $employees[mb_strtolower(trim((string) $e->employee_id))] = $e;
        }
        $items = [];
        $seen = [];
        for ($r = $start; $r < count($grid); $r++) {
            $row = $grid[$r];
            $code = $this->str($row[$col['code']] ?? null);
            $statusText = $this->str($row[$col['status']] ?? null);
            // Arabic title rows and blank lines have no usable employee number / status.
            if ($code === null || ($statusText === null && !isset($employees[mb_strtolower($code)])) || preg_match('/\p{Arabic}/u', $code)) {
                continue;
            }
            $excelRow = $r + 1;
            $summary['rows']++;

            $employee = $employees[mb_strtolower($code)] ?? null;
            if (!$employee) {
                $this->issue($excelRow, 'error', 'unknown_employee', 'code', __('Unknown employee number: :code', ['code' => $code]));
                continue;
            }
            $map = $statusText !== null ? (self::STATUS_MAP[$this->norm($statusText)] ?? null) : null;
            if (!$map) {
                $this->issue($excelRow, 'error', 'unknown_status', 'status', __('Unknown exit status: :v', ['v' => $statusText ?? '']));
                continue;
            }
            [$final, $type, $outcome] = $map;
            $notes = isset($col['notes']) ? $this->str($row[$col['notes']] ?? null) : null;
            $lwd = null;
            if ($notes !== null && preg_match('/last\s+working\s+day\s*:?\s*(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})/i', $notes, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                $lwd = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            $lwd ??= isset($col['permission']) ? $this->date($row[$col['permission']] ?? null) : null;
            if ($lwd === null) {
                $this->issue($excelRow, 'error', 'bad_date', 'last_working_day', __('No last working day found (write "Last working day dd/mm/yyyy" in Notes).'));
                continue;
            }
            if ($type === null) {
                $type = $notes !== null && preg_match('/resign/i', $notes) ? 'resignation' : 'termination';
                if ($type === 'termination') {
                    $this->issue($excelRow, 'warning', 'exit_type_assumed', 'status', __('The exit type is not stated: saved as termination.'));
                }
            } elseif ($final === 'transferred') {
                $this->issue($excelRow, 'warning', 'exit_type_assumed', 'status', __('The exit type is not stated: saved as resignation (change of employer).'));
            }
            $key = $employee->id . '|' . $lwd;
            $dup = isset($seen[$key]) || HrExitCase::forCompany($cid)->where('employee_id', $employee->id)->where('status', 'closed')->whereDate('last_working_day', $lwd)->exists();
            if ($dup) {
                $summary['duplicates_skipped']++;
                $this->issue($excelRow, 'warning', 'duplicate', 'code', __('Already imported: :code', ['code' => $code]));
                continue;
            }
            if (HrExitCase::forCompany($cid)->where('employee_id', $employee->id)->open()->exists()) {
                $this->issue($excelRow, 'warning', 'open_case', 'code', __('This employee has an open exit case: skipped.'));
                continue;
            }
            $seen[$key] = true;
            $summary['cases_new']++;
            $summary['by_final_status'][$final] = ($summary['by_final_status'][$final] ?? 0) + 1;
            $summary['by_exit_type'][$type] = ($summary['by_exit_type'][$type] ?? 0) + 1;
            $items[] = ['employee' => $employee, 'final' => $final, 'type' => $type, 'outcome' => $outcome, 'lwd' => $lwd, 'notes' => $notes];
        }

        return ['items' => $items, 'summary' => $summary];
    }

    private function apply(array $items, int $cid, ?User $actor): void
    {
        foreach ($items as $item) {
            $employee = $item['employee'];
            $case = HrExitCase::createForCompany($cid, [
                'employee_id' => $employee->id, 'exit_type' => $item['type'], 'residence_outcome' => $item['outcome'], 'request_date' => $item['lwd'],
                'last_working_day' => $item['lwd'], 'status' => 'closed', 'final_status' => $item['final'], 'closed_at' => now(), 'closed_by' => $actor?->id,
                'hr_notes' => mb_substr('Imported from the Cancelled sheet' . ($item['notes'] ? ': ' . $item['notes'] : ''), 0, 2000),
            ], $actor?->id);
            $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $employee->id)->first();
            if ($profile) {
                $profile->update(['status' => $item['final']]);
            } else {
                HrEmployeeProfile::createForCompany($cid, ['employee_id' => $employee->id, 'status' => $item['final']], $actor?->id);
            }
            if ($employee->user_id) {
                \Workdo\HrAdvanced\Services\Exit\ExitCaseService::revokeAccess($cid, (int) $employee->user_id);
            }
            ExitEventLogger::log($case, 'imported', $actor, null, ['final_status' => $item['final']]);
        }
    }
}
