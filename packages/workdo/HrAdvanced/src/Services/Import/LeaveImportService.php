<?php

namespace Workdo\HrAdvanced\Services\Import;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;
use Workdo\HrAdvanced\Services\Leave\OnLeaveSync;

/**
 * Leave history import from the staff workbook. Sheets (matched by name, any that exist are read, case and spacing ignored):
 *   "On Leave" (current list: type of leave, outward From, inward To = return date, days approved, air passage due, destination),
 *   "sick leave" (kind sick), "local leave" (kind local), "absences" (kind unpaid), "Maternity and Pilgrimage" and "Unpaid" (type of leave column).
 * Each sheet has a header row (found by an "Employee code" title: Code / Salary No. ...) and one or two sub-header rows below it; columns are
 * matched by header text. When From / To / days titles are missing the columns are found by position: the first two date columns to the right of
 * the employee code (and type) column, and the first numeric column after them.
 *
 * Same rules as the staff import: run($commit = false) is the DRY RUN (nothing saved); run(true) analyses again and, only when there is no error,
 * saves everything in one transaction. Re-importing is safe: a leave with the same employee + kind + from + to is skipped (warning), never duplicated.
 * Errors (row numbered, sheet named): unknown_employee, no_user, unknown_type, bad_date, date_order, overlap, no_policy, invalid_value, missing_column, too_many_rows.
 * Imported leaves are history: Hrm status approved, state `ended` (or `approved` when the leave runs today or later), ledger "taken" rows flagged
 * imported (source `import`), no payroll items, no alerts. Profile status is synced (a leave still running puts the person on leave).
 */
class LeaveImportService
{
    public const MAX_ROWS = 5000;
    public const MAX_REPORTED_ISSUES = 500;
    private const MAX_COLUMN = 26;
    private const MAX_UNCOMPRESSED_BYTES = 52428800;
    private const MAX_ZIP_ENTRIES = 300;

    /** normalised sheet name => [default kind (null = from the type column), "To" is the return date] */
    private const SHEETS = [
        'on leave' => [null, true],
        'sick leave' => ['sick', false],
        'local leave' => ['local', false],
        'absences' => ['unpaid', false],
        'maternity and pilgrimage' => [null, false],
        'unpaid' => [null, false],
    ];

    private const CODE_TITLES = ['code', 'salary no', 'employee no', 'employee number', 'employee id', 'emp no', 'emp id', 'staff no', 'staff number'];
    private const TYPE_TITLES = ['type of leave', 'leave type', 'type'];
    private const FROM_TITLES = ['from', 'leave from', 'start date', 'date from', 'start'];
    private const TO_TITLES = ['to', 'leave to', 'end date', 'date to', 'end'];
    private const DAYS_TITLES = ['days paid', 'number of days approved', 'number of days', 'days', 'no of days', 'days approved'];
    private const TICKET_TITLES = ['air passage due', 'air ticket due', 'air ticket'];
    private const DESTINATION_TITLES = ['destination'];

    /** type text (normalised) => kind */
    private const TYPE_MAP = [
        'annual' => 'annual', 'annual leave' => 'annual', 'vacation' => 'annual', 'business' => 'business', 'business leave' => 'business',
        'emergency' => 'emergency', 'emergency leave' => 'emergency', 'unpaid' => 'unpaid', 'unpaid leave' => 'unpaid', 'absence' => 'unpaid', 'absent' => 'unpaid',
        'local' => 'local', 'local leave' => 'local', 'sick' => 'sick', 'sick leave' => 'sick', 'undertime' => 'undertime', 'under time' => 'undertime',
        'maternity' => 'maternity', 'maternity leave' => 'maternity', 'hajj' => 'hajj', 'haj' => 'hajj', 'hajj leave' => 'hajj', 'pilgrimage' => 'hajj',
        'omrah' => 'omrah', 'omra' => 'omrah', 'umrah' => 'omrah', 'omrah leave' => 'omrah',
    ];

    private array $issues = [];
    private array $issueCounts = [];

    public function __construct(private LeavePolicyResolver $policies, private LeaveBalanceService $balances, private OnLeaveSync $sync)
    {
    }

    public function run(string $path, int $companyId, ?User $actor, bool $commit, array $options = []): array
    {
        $this->issues = [];
        $this->issueCounts = [];
        $report = [
            'ok' => false, 'committed' => false, 'type' => 'leave', 'sheets' => [], 'summary' => [], 'issues' => [], 'issue_counts' => [], 'issues_truncated' => false,
        ];

        try {
            $grids = $this->readSheets($path);
        } catch (\Throwable $e) {
            $this->issue('', 0, 'error', 'unreadable_file', null, __('The file could not be read as an Excel workbook.'));

            return $this->finish($report);
        }
        if ($grids === null) {
            return $this->finish($report);
        }
        if (!$grids) {
            $this->issue('', 0, 'error', 'missing_column', null, __('No leave sheet was found (expected: On Leave, sick leave, local leave, absences, Maternity and Pilgrimage, Unpaid).'));

            return $this->finish($report);
        }

        $plan = $this->buildPlan($grids, $companyId, $report);
        $report['summary'] = $plan['summary'];

        if ($commit && ($this->issueCounts['error'] ?? 0) === 0) {
            DB::transaction(function () use ($plan, $companyId, $actor) {
                $this->apply($plan['items'], $companyId, $actor);
            });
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

    private function issue(string $sheet, int $row, string $severity, string $type, ?string $field, string $message): void
    {
        $this->issues[] = ['sheet' => $sheet, 'row' => $row, 'severity' => $severity, 'type' => $type, 'field' => $field, 'message' => $message];
        $this->issueCounts[$severity] = ($this->issueCounts[$severity] ?? 0) + 1;
    }

    // ------------------------------------------------------------ reading

    /** @return array<string, array{grid: array, default: ?string, to_is_return: bool}>|null sheet title => data */
    private function readSheets(string $path): ?array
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
            $this->issue('', 0, 'error', 'unreadable_file', null, __('The workbook is too large to import.'));

            return null;
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        $wanted = [];
        foreach ($reader->listWorksheetNames($path) as $name) {
            if (isset(self::SHEETS[$this->norm($name)])) {
                $wanted[] = $name;
            }
        }
        if (!$wanted) {
            return [];
        }
        $reader->setLoadSheetsOnly($wanted);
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
        $out = [];
        foreach ($wanted as $name) {
            $sheet = $book->getSheetByName($name);
            $grid = $sheet->toArray(null, false, false, false);
            foreach ($grid as $r => $row) {
                foreach ($row as $c => $value) {
                    if (is_string($value) && str_starts_with($value, '=')) {
                        $grid[$r][$c] = $sheet->getCell([$c + 1, $r + 1])->getOldCalculatedValue();
                    }
                }
            }
            if (count($grid) > self::MAX_ROWS + 20) {
                $this->issue($name, 0, 'error', 'too_many_rows', null, __('The sheet has more than :max rows.', ['max' => self::MAX_ROWS]));
                continue;
            }
            [$default, $toIsReturn] = self::SHEETS[$this->norm($name)];
            $out[$name] = ['grid' => $grid, 'default' => $default, 'to_is_return' => $toIsReturn];
        }
        $book->disconnectWorksheets();

        return $out;
    }

    private function norm(mixed $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(trim((string) $text))));
    }

    // ------------------------------------------------------------ analysis

    private function buildPlan(array $grids, int $cid, array &$report): array
    {
        $employees = [];
        foreach (Employee::where('created_by', $cid)->get(['id', 'employee_id', 'user_id']) as $e) {
            $employees[mb_strtolower(trim((string) $e->employee_id))] = $e;
        }
        $defaultsReady = HrLeavePolicy::forCompany($cid)->whereNull('grade_id')->whereNull('establishment_id')->count() >= count(HrLeavePolicy::KINDS);
        $existingKeys = [];
        $existingRanges = [];
        $existing = LeaveApplication::query()->from('leave_applications as a')->leftJoin('hra_leave_details as d', 'd.leave_application_id', '=', 'a.id')
            ->where('a.created_by', $cid)->whereIn('a.status', ['pending', 'approved'])->get(['a.employee_id', 'a.start_date', 'a.end_date', 'd.kind', 'd.state']);
        foreach ($existing as $row) {
            $existingRanges[(int) $row->employee_id][] = [substr((string) $row->start_date, 0, 10), substr((string) $row->end_date, 0, 10)];
            if ($row->kind) {
                $existingKeys[(int) $row->employee_id . '|' . $row->kind . '|' . substr((string) $row->start_date, 0, 10) . '|' . substr((string) $row->end_date, 0, 10)] = true;
            }
        }

        $items = [];
        $seen = [];
        $planRanges = [];
        $summary = ['rows' => 0, 'leaves_new' => 0, 'duplicates_skipped' => 0, 'ledger_rows' => 0, 'active_now' => 0, 'by_sheet' => [], 'by_kind' => []];
        $today = now()->toDateString();

        foreach ($grids as $sheetName => $sheet) {
            $grid = $sheet['grid'];
            $columns = $this->locate($grid, $sheetName, $sheet['to_is_return']);
            if ($columns === null) {
                continue;
            }
            [$dataStart, $col] = $columns;
            $report['sheets'][] = ['sheet' => $sheetName, 'first_data_row' => $dataStart + 1, 'columns' => $col['titles']];
            $sheetRows = 0;
            $sheetNew = 0;

            for ($r = $dataStart; $r < count($grid); $r++) {
                $row = $grid[$r];
                $excelRow = $r + 1;
                $code = $this->str($row[$col['code']] ?? null);
                if ($code === null) {
                    continue;
                }
                $rawFrom = $row[$col['from']] ?? null;
                $rawTo = isset($col['to']) ? ($row[$col['to']] ?? null) : null;
                $rawDays = isset($col['days']) ? ($row[$col['days']] ?? null) : null;
                if ($this->str($rawFrom) === null && $this->str($rawTo) === null && $this->str($rawDays) === null) {
                    continue; // a code with no leave data (totals, leftovers)
                }
                $summary['rows']++;
                $sheetRows++;

                $employee = $employees[mb_strtolower($code)] ?? null;
                if (!$employee) {
                    $this->issue($sheetName, $excelRow, 'error', 'unknown_employee', 'code', __('Unknown employee number: :code', ['code' => $code]));
                    continue;
                }
                if (!$employee->user_id) {
                    $this->issue($sheetName, $excelRow, 'error', 'no_user', 'code', __('Employee :code has no user account.', ['code' => $code]));
                    continue;
                }

                // type
                $typeText = isset($col['type']) ? $this->str($row[$col['type']] ?? null) : null;
                $kind = $typeText !== null ? (self::TYPE_MAP[$this->norm($typeText)] ?? null) : $sheet['default'];
                if ($kind === null && $typeText === null) {
                    $kind = $sheet['default'];
                }
                if ($kind === null) {
                    $this->issue($sheetName, $excelRow, 'error', 'unknown_type', 'type', $typeText === null ? __('The leave type is missing.') : __('Unknown leave type: :type', ['type' => $typeText]));
                    continue;
                }

                // dates
                $badFrom = $badTo = false;
                $from = $this->date($rawFrom, $badFrom);
                $to = $this->date($rawTo, $badTo);
                if ($from === null || $badFrom || $badTo) {
                    $this->issue($sheetName, $excelRow, 'error', 'bad_date', $from === null || $badFrom ? 'from' : 'to', __('The leave dates are missing or not valid.'));
                    continue;
                }
                $badDays = false;
                $days = $this->number($rawDays, $badDays);
                if ($badDays || ($days !== null && ($days < 0 || $days > 366))) {
                    $this->issue($sheetName, $excelRow, 'error', 'invalid_value', 'days', __('The number of days is not valid.'));
                    continue;
                }
                $fromDate = Carbon::parse($from);
                if ($sheet['to_is_return']) {
                    $end = $to ? Carbon::parse($to)->subDay() : ($days !== null && $days >= 1 ? $fromDate->copy()->addDays((int) ceil($days) - 1) : $fromDate->copy());
                } else {
                    $end = $to ? Carbon::parse($to) : ($days !== null && $days > 1 ? $fromDate->copy()->addDays((int) ceil($days) - 1) : $fromDate->copy());
                }
                if ($end->lt($fromDate)) {
                    $this->issue($sheetName, $excelRow, 'error', 'date_order', 'to', __('The end date is before the start date.'));
                    continue;
                }
                $span = (int) $fromDate->diffInDays($end) + 1;
                if ($span > 366) {
                    $this->issue($sheetName, $excelRow, 'error', 'invalid_value', 'to', __('The leave is longer than a year.'));
                    continue;
                }
                $start = $fromDate->toDateString();
                $endDate = $end->toDateString();
                $half = $span === 1 && $days !== null && $days > 0 && $days < 1;
                $leaveDays = $kind === 'undertime' ? 0.0 : ($days !== null && $days > 0 ? round($days, 2) : (float) $span);

                // duplicates (skipped, listed) and overlaps (errors)
                $key = $employee->user_id . '|' . $kind . '|' . $start . '|' . $endDate;
                if (isset($existingKeys[$key]) || isset($seen[$key])) {
                    $summary['duplicates_skipped']++;
                    $this->issue($sheetName, $excelRow, 'warning', 'duplicate', null, __('Already imported or repeated in the file: :code :from to :to (skipped).', ['code' => $code, 'from' => $start, 'to' => $endDate]));
                    continue;
                }
                $overlap = false;
                foreach (array_merge($existingRanges[(int) $employee->user_id] ?? [], $planRanges[(int) $employee->user_id] ?? []) as [$a, $b]) {
                    if ($a <= $endDate && $b >= $start) {
                        $overlap = true;
                        break;
                    }
                }
                if ($overlap) {
                    $this->issue($sheetName, $excelRow, 'error', 'overlap', 'from', __('Overlaps another leave of :code (:from to :to).', ['code' => $code, 'from' => $start, 'to' => $endDate]));
                    continue;
                }
                if ($defaultsReady && !HrLeavePolicy::forCompany($cid)->where('kind', $kind)->whereNotNull('leave_type_id')->exists()) {
                    $this->issue($sheetName, $excelRow, 'error', 'no_policy', 'type', __('No leave policy for :kind.', ['kind' => $kind]));
                    continue;
                }

                $seen[$key] = true;
                $planRanges[(int) $employee->user_id][] = [$start, $endDate];
                $ticket = isset($col['ticket']) ? $this->str($row[$col['ticket']] ?? null) : null;
                $items[] = [
                    'sheet' => $sheetName, 'row' => $excelRow, 'employee_id' => (int) $employee->id, 'user_id' => (int) $employee->user_id, 'kind' => $kind,
                    'start' => $start, 'end' => $endDate, 'days' => $leaveDays, 'half' => $half,
                    'ticket' => $ticket !== null && in_array(mb_strtolower($ticket), ['yes', 'y', 'true', '1'], true) ? 'company' : 'none',
                    'destination' => isset($col['destination']) ? $this->clip($this->str($row[$col['destination']] ?? null), 100) : null,
                ];
                $sheetNew++;
                $summary['leaves_new']++;
                $summary['by_kind'][$kind] = ($summary['by_kind'][$kind] ?? 0) + 1;
                if ($kind !== 'undertime' && $leaveDays > 0) {
                    $summary['ledger_rows']++;
                }
                if ($endDate >= $today) {
                    $summary['active_now']++;
                }
            }
            $summary['by_sheet'][$sheetName] = ['rows' => $sheetRows, 'new' => $sheetNew];
        }

        return ['items' => $items, 'summary' => $summary];
    }

    /**
     * Header row and column positions of one sheet.
     * @return array{0:int, 1:array}|null [first data row index, columns {code, from, to?, days?, type?, ticket?, destination?, titles}]
     */
    private function locate(array $grid, string $sheet, bool $toIsReturn): ?array
    {
        $headerRow = null;
        $codeCol = null;
        for ($r = 0; $r < min(15, count($grid)) && $headerRow === null; $r++) {
            foreach ($grid[$r] as $c => $cell) {
                if ($cell !== null && in_array($this->norm($cell), self::CODE_TITLES, true)) {
                    $headerRow = $r;
                    $codeCol = $c;
                    break;
                }
            }
        }
        if ($headerRow === null) {
            $this->issue($sheet, 0, 'error', 'missing_column', 'code', __('No header row with an employee code column (Code / Salary No.) was found in the first 15 rows.'));

            return null;
        }
        // Title rows: the header row and the sub-header rows below it, up to the first data row (employee code cell with a digit).
        $titleRows = [$headerRow];
        $dataStart = $headerRow + 1;
        while ($dataStart < count($grid) && $dataStart <= $headerRow + 4) {
            $codeCell = $this->str($grid[$dataStart][$codeCol] ?? null);
            if ($codeCell !== null && preg_match('/\d/', $codeCell)) {
                break;
            }
            $titleRows[] = $dataStart;
            $dataStart++;
        }
        $titles = [];
        foreach ($titleRows as $tr) {
            foreach ($grid[$tr] as $c => $cell) {
                $n = $cell === null ? '' : $this->norm($cell);
                if ($n !== '') {
                    $titles[$c][] = $n;
                }
            }
        }
        $find = function (array $aliases, int $after = -1) use ($titles) {
            foreach ($aliases as $alias) {
                foreach ($titles as $c => $names) {
                    if ($c > $after && in_array($alias, $names, true)) {
                        return $c;
                    }
                }
            }

            return null;
        };

        $type = $find(self::TYPE_TITLES, $codeCol);
        $from = $find(self::FROM_TITLES, $codeCol);
        $to = $from !== null ? $find(self::TO_TITLES, $from) : $find(self::TO_TITLES, $codeCol);
        $days = $find(self::DAYS_TITLES, $codeCol);

        // Position fallback: date columns to the right of the code (and type) column, then the first numeric column after them.
        if ($from === null) {
            $dateCols = $this->dateColumns($grid, $dataStart, max($codeCol, $type ?? -1));
            $from = $dateCols[0] ?? null;
            $to = $to ?? ($dateCols[1] ?? null);
            if ($from !== null && $days === null) {
                $days = $this->numericColumnAfter($grid, $dataStart, $to ?? $from);
            }
        }
        if ($from === null) {
            $this->issue($sheet, $headerRow + 1, 'error', 'missing_column', 'from', __('The leave start date (From) column was not found.'));

            return null;
        }
        $names = ['code' => $codeCol, 'type' => $type, 'from' => $from, 'to' => $to, 'days' => $days];
        $out = ['code' => $codeCol, 'from' => $from, 'titles' => []];
        foreach ($names as $field => $c) {
            if ($c !== null) {
                $out['titles'][$field] = trim((string) ($grid[$headerRow][$c] ?? '')) ?: ($titles[$c][0] ?? '#' . ($c + 1));
                if ($field !== 'code' && $field !== 'from') {
                    $out[$field] = $c;
                }
            }
        }
        $ticket = $find(self::TICKET_TITLES, $codeCol);
        $destination = $find(self::DESTINATION_TITLES, $codeCol);
        $ticket !== null && $out['ticket'] = $ticket;
        $destination !== null && $out['destination'] = $destination;

        return [$dataStart, $out];
    }

    /** Columns right of $after whose filled cells (first 60 data rows) are mostly dates, in column order. */
    private function dateColumns(array $grid, int $dataStart, int $after): array
    {
        $stats = [];
        for ($r = $dataStart; $r < min(count($grid), $dataStart + 60); $r++) {
            foreach ($grid[$r] as $c => $cell) {
                if ($c <= $after || $this->str($cell) === null) {
                    continue;
                }
                $bad = false;
                $isDate = $this->date($cell, $bad) !== null && !$bad && !(is_numeric($cell) && (float) $cell < 20000);
                $stats[$c]['filled'] = ($stats[$c]['filled'] ?? 0) + 1;
                $stats[$c]['dates'] = ($stats[$c]['dates'] ?? 0) + ($isDate ? 1 : 0);
            }
        }
        ksort($stats);

        return array_keys(array_filter($stats, fn ($s) => $s['filled'] > 0 && $s['dates'] / $s['filled'] >= 0.8));
    }

    private function numericColumnAfter(array $grid, int $dataStart, int $after): ?int
    {
        $stats = [];
        for ($r = $dataStart; $r < min(count($grid), $dataStart + 60); $r++) {
            foreach ($grid[$r] as $c => $cell) {
                if ($c <= $after || $this->str($cell) === null) {
                    continue;
                }
                $stats[$c]['filled'] = ($stats[$c]['filled'] ?? 0) + 1;
                $stats[$c]['numeric'] = ($stats[$c]['numeric'] ?? 0) + (is_numeric($cell) && (float) $cell < 1000 ? 1 : 0);
            }
        }
        ksort($stats);
        foreach ($stats as $c => $s) {
            if ($s['numeric'] / $s['filled'] >= 0.8) {
                return $c;
            }
            break; // only the column right next to the dates counts
        }

        return null;
    }

    // ------------------------------------------------------------ saving

    private function apply(array $items, int $cid, ?User $actor): void
    {
        $this->policies->ensureDefaults($cid);
        $policies = $this->policies->all($cid);
        $profiles = HrEmployeeProfile::forCompany($cid)->get(['employee_id', 'grade_id', 'establishment_id'])->keyBy('employee_id');
        $today = now()->toDateString();
        $actorId = $actor?->id ?? $cid;
        $active = [];

        foreach ($items as $item) {
            $profile = $profiles->get($item['employee_id']);
            $policy = LeavePolicyResolver::pick($policies, $item['kind'], $profile?->grade_id, $profile?->establishment_id);
            $ended = $item['end'] < $today;

            $application = new LeaveApplication();
            $application->fill([
                'employee_id' => $item['user_id'], 'leave_type_id' => $policy?->leave_type_id, 'start_date' => $item['start'], 'end_date' => $item['end'],
                'total_days' => (int) ceil(max($item['days'], $item['kind'] === 'undertime' ? 1 : 0)), 'reason' => 'Imported leave history', 'status' => 'approved',
                'is_half_day' => $item['half'] || $item['kind'] === 'undertime', 'half_day_type' => ($item['half'] || $item['kind'] === 'undertime') ? 'after' : null,
                'approved_by' => $actorId, 'approved_at' => now(), 'creator_id' => $actorId, 'created_by' => $cid,
            ]);
            $application->save();

            $detail = HrLeaveDetail::createForCompany($cid, [
                'leave_application_id' => $application->id, 'employee_id' => $item['employee_id'], 'kind' => $item['kind'], 'state' => $ended ? 'ended' : 'approved',
                'policy_id' => $policy?->id, 'days' => $item['days'], 'ticket_option' => $item['ticket'], 'destination_country' => $item['destination'],
                'delay_days' => $ended ? 0 : null, 'delay_treatment' => $ended ? 'none' : null, 'returned_at' => $ended ? now() : null,
                'rejoin_notes' => $ended ? 'Imported leave history' : null, 'is_imported' => true,
            ], $actorId);

            $this->balances->postTaken($detail, $application, $actorId, true);
            if (!$ended && $item['kind'] !== 'undertime') {
                $active[$item['employee_id']] = true;
            }
        }
        foreach (array_keys($active) as $employeeId) {
            $this->sync->syncEmployee($cid, (int) $employeeId);
        }
    }

    // ------------------------------------------------------------ coercion

    private function clip(?string $v, int $max): ?string
    {
        return $v === null ? null : mb_substr($v, 0, $max);
    }

    private function str(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_float($v) || is_int($v)) {
            $v = floor((float) $v) == (float) $v ? sprintf('%.0f', $v) : (string) $v;
        }
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }

    private function isEmptyMarker(string $v): bool
    {
        return in_array(mb_strtolower($v), ['n/a', 'na', 'n.a', '-', '--', 'none', 'nil', 'null', 'not applicable', 'pending', 'tbd'], true);
    }

    private function date(mixed $v, ?bool &$bad = false): ?string
    {
        $bad = false;
        if ($v === null || (is_string($v) && (trim($v) === '' || $this->isEmptyMarker(trim($v))))) {
            return null;
        }
        if (is_numeric($v)) {
            $n = (float) $v;
            if ($n < 1 || $n > 109574) {
                $bad = true;

                return null;
            }

            return XlDate::excelToDateTimeObject($n)->format('Y-m-d');
        }
        $text = trim((string) $v);
        foreach (['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'j M Y', 'd-M-Y', 'j F Y', 'd/m/y'] as $format) {
            $d = \DateTime::createFromFormat('!' . $format, $text);
            $errors = \DateTime::getLastErrors();
            if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && (int) $d->format('Y') >= 1900 && (int) $d->format('Y') <= 2200) {
                return $d->format('Y-m-d');
            }
        }
        $bad = true;

        return null;
    }

    private function number(mixed $v, ?bool &$bad = false): ?float
    {
        $bad = false;
        if ($v === null || (is_string($v) && (trim($v) === '' || $this->isEmptyMarker(trim($v))))) {
            return null;
        }
        if (is_numeric($v)) {
            return round((float) $v, 2);
        }
        $clean = str_replace([',', ' ', "\xC2\xA0"], '', trim((string) $v));
        if (is_numeric($clean)) {
            return round((float) $clean, 2);
        }
        $bad = true;

        return null;
    }
}
