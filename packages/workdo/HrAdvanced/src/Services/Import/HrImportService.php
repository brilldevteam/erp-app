<?php

namespace Workdo\HrAdvanced\Services\Import;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrEstablishment;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Models\HrPassportMovement;
use Workdo\HrAdvanced\Models\HrPerformanceReview;
use Workdo\HrAdvanced\Models\HrSalaryHistory;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\EmployeeProvisioner;

/**
 * Excel import of the staff list ("Master List" sheet, or the first sheet) and, by default, of the ex-staff on the sheet "Cancelled".
 *
 * Ex-staff (option include_cancelled, default true): when the workbook has a sheet named "Cancelled" (same column layout as the Master List) every row
 * of it goes through the SAME row mapping and creates / updates the employee + profile (+ documents, salary data) with sign-in disabled. The profile
 * status comes from ExitImportService::finalStatus() (cancelled / transferred), so it matches what the exit import sets afterwards. A code that is on
 * both sheets is an error `duplicate_employee`. The closed exit cases are still created by ExitImportService, run separately AFTER this import.
 *
 * Email addresses: a duplicate inside the file, or an address already used by another user, is only a WARNING `duplicate_email`: the first row keeps
 * the address, later rows get the `<employee no>@import.local` placeholder login address.
 *
 * Layout: a header row with English column titles (found automatically among the first 15 rows, any order). When the row(s) above the
 * header carry group titles ("Salary Data", "Driving licenses"...) they tell apart columns that share a title such as "Expiry Date" or
 * "Total". A second header row in Arabic right below the header is skipped. Columns are matched by header text (case, spaces and
 * punctuation do not matter), never by letter. Required columns: an employee number ("Salary No." / "Employee No") and "Name".
 *
 * run($commit = false) is the DRY RUN: it saves nothing and returns the report. run($commit = true) analyses again and, only when there
 * is no error, saves everything in one transaction in this order: masters, establishments, employees (+ login-disabled user + profile),
 * documents, salary history and performance review, passport custody, superiors. Errors stop the import (all or nothing); warnings do not.
 * Employees are matched by employee number, so importing the same file again updates rather than duplicates.
 */
class HrImportService
{
    public const MAX_ROWS = 5000;
    public const MAX_REPORTED_ISSUES = 500;

    /** field => [aliases in priority order, group regex (matched against the title above the column) or null] */
    private const FIELDS = [
        'employee_no' => [['salary no', 'employee no', 'employee number', 'employee id', 'emp no', 'emp id', 'staff no', 'staff number'], null],
        'name' => [['name', 'employee name', 'full name'], null],
        'name_ar' => [['arabic name', 'name arabic', 'name ar'], null],
        'file_no' => [['file no', 'file number'], null],
        'superior' => [['superior', 'direct superior', 'manager', 'reports to'], null],
        'grade' => [['grade', 'category'], null],
        'qid' => [['id no', 'qid', 'qid no', 'qid number', 'id number'], null],
        'qid_expiry' => [['id expiry date', 'id expiry', 'qid expiry', 'qid expiry date'], null],
        'gender' => [['gender', 'sex'], null],
        'work_permit_expiry' => [['work permit expires', 'work permit expiry', 'work permit expiry date'], null],
        'id_profession' => [['id profession', 'profession on id'], null],
        'job_title' => [['main job', 'job title', 'job', 'position'], null],
        'nationality' => [['nationality'], null],
        'passport_location' => [['passport location'], null],
        'passport_no' => [['passport no', 'passport number'], null],
        'passport_expiry' => [['passport validity', 'passport expiry', 'passport expiry date'], null],
        'last_vacation' => [['date of last vacation', 'last vacation'], null],
        'last_rejoin' => [['date of last re joining', 'date of last rejoining', 'last rejoin', 'last rejoining'], null],
        'joining_date' => [['date of joining', 'joining date'], null],
        'work_location' => [['place of work', 'work location'], null],
        'department' => [['department'], null],
        'branch' => [['branch'], null],
        'basic_salary' => [['basic salary'], null],
        'accommodation' => [['accommodation allowance'], null],
        'transport' => [['transportation allowance', 'transport allowance'], null],
        'other_allowance' => [['other allowance', 'other allowances'], null],
        'mobile_allowance' => [['mobile allowance'], null],
        'total_salary' => [['total', 'total salary', 'gross salary'], '/salary/i'],
        'last_contract_date' => [['date of last contract', 'last contract date'], null],
        'contract_salary' => [['salary as per contract', 'contract salary'], null],
        'old_salary' => [['old salary'], null],
        'last_increment_date' => [['date of last increment', 'last increment date'], null],
        'increment_amount' => [['increment amount'], null],
        'review_date' => [['date', 'review date', 'performance date'], '/performance/i'],
        'review_percentage' => [['percentage', 'performance percentage', 'performance score'], '/performance/i'],
        'review_rating' => [['rating', 'performance rating'], '/performance/i'],
        'education' => [['education', 'educational attainment', 'التحصيل العلمي'], null],
        'nda' => [['nda', 'nda signed', 'non disclosure agreement', 'إتفاقية عدم الإفشاء', 'اتفاقية عدم الإفشاء'], null],
        'dob' => [['date of birth', 'dob', 'birth date'], null],
        'mobile' => [['mobile no', 'mobile', 'mobile number', 'phone'], null],
        'email' => [['email', 'e mail', 'email address'], null],
        'health_card_type' => [['type', 'health card type'], '/medical|health card|insurance/i'],
        'health_card_no' => [['card number', 'health card number', 'health card no'], '/medical|health card|insurance/i'],
        'health_card_expiry' => [['expiry date', 'health card expiry'], '/medical|health card|insurance/i'],
        'driving_expiry' => [['expiry date', 'driving licence expiry', 'driving license expiry'], '/driving/i'],
        'health_cert_expiry' => [['expiry date', 'health certificate expiry'], '/health certificate/i'],
        'covid_status' => [['status', 'covid status', 'vaccination status'], '/covid|vaccin/i'],
        'covid_vaccine' => [['vaccine name'], null],
        'covid_dose_1' => [['date of first dose'], null],
        'covid_dose_2' => [['date of second dose'], null],
        'covid_dose_3' => [['date of third dose'], null],
        'covid_booster' => [['date of booster dose'], null],
        'covid_expiry' => [['date of expiry', 'covid expiry'], null],
        'computer_card' => [['computer card number', 'establishment card number', 'computer card no'], null],
        'sponsor' => [['sponsor', 'sponsor name', 'establishment', 'establishment name'], null],
        'annual_leave_days' => [['annual leave days', 'annual leave'], null],
        'air_destination' => [['destination', 'air ticket destination'], null],
        'air_per_contract' => [['as per contract', 'air ticket as per contract'], '/air ticket/i'],
        'status' => [['status'], null],
        'exit_permission' => [['exit permission'], null],
        'notes' => [['notes', 'remarks'], null],
    ];

    private const MASTER_FIELDS = ['grade' => 'grade', 'nationality' => 'nationality', 'job_title' => 'job_title', 'id_profession' => 'id_profession', 'work_location' => 'work_location'];

    private const STATUS_MAP = [
        'working' => 'working', 'active' => 'working', 'on leave' => 'on_leave', 'leave' => 'on_leave', 'vacation' => 'on_leave',
        'runaway' => 'absconded', 'run away' => 'absconded', 'absconded' => 'absconded', 'absconding' => 'absconded',
        'under termination' => 'under_cancellation', 'under cancellation' => 'under_cancellation', 'termination' => 'under_cancellation',
        'cancelled' => 'cancelled', 'canceled' => 'cancelled', 'canceld' => 'cancelled', 'terminated' => 'cancelled', 'transferred' => 'transferred',
        'change sponsor' => 'transferred', 'change sponser' => 'transferred', 'change to our sponsor' => 'transferred', 'change to our sponser' => 'transferred',
    ];

    /** Name of the ex-staff sheet. */
    public const EX_STAFF_SHEET = 'Cancelled';

    private string $currentSheet = '';

    private array $issues = [];
    private array $issueCounts = [];

    /**
     * @param array{create_masters?: bool} $options create_masters (default true): unknown masters/departments are created; when false they are errors.
     */
    public function run(string $path, int $companyId, ?User $actor, bool $commit, array $options = []): array
    {
        $this->issues = [];
        $this->issueCounts = [];
        $this->currentSheet = '';
        $createMasters = $options['create_masters'] ?? true;
        $includeCancelled = $options['include_cancelled'] ?? true;

        $report = [
            'ok' => false, 'committed' => false, 'sheet' => null, 'header_row' => null, 'columns' => [],
            'summary' => [], 'new_masters' => [], 'issues' => [], 'issue_counts' => [], 'issues_truncated' => false,
        ];

        try {
            $grid = $this->readGrid($path, $report);
        } catch (\Throwable $e) {
            $this->issue(0, 'error', 'unreadable_file', null, __('The file could not be read as an Excel workbook.'));

            return $this->finish($report);
        }
        if ($grid === null) {
            return $this->finish($report);
        }

        [$headerIndex, $columns] = $this->locateColumns($grid, $report);
        if ($columns === null) {
            return $this->finish($report);
        }
        foreach (['employee_no' => 'Salary No. / Employee No', 'name' => 'Name'] as $required => $label) {
            if (!isset($columns[$required])) {
                $this->issue(0, 'error', 'missing_column', $required, __('Required column not found: :column', ['column' => $label]));
            }
        }
        if ($this->issueCounts) {
            return $this->finish($report);
        }

        $segments = [['grid' => $grid, 'header' => $headerIndex, 'columns' => $columns, 'titles' => $report['columns'], 'ex' => false, 'sheet' => (string) $report['sheet']]];
        if ($includeCancelled && $this->norm($report['sheet']) !== $this->norm(self::EX_STAFF_SHEET)) {
            $exReport = ['sheet' => null, 'header_row' => null, 'columns' => []];
            try {
                $this->currentSheet = self::EX_STAFF_SHEET;
                $exGrid = $this->readGrid($path, $exReport, true);
            } catch (\Throwable $e) {
                $this->issue(0, 'error', 'unreadable_file', null, __('The file could not be read as an Excel workbook.'));
                $exGrid = null;
            }
            if ($exGrid === null) {
                return $this->finish($report);
            }
            if ($exGrid) {
                [$exHeader, $exColumns] = $this->locateColumns($exGrid, $exReport);
                if ($exColumns === null) {
                    return $this->finish($report);
                }
                foreach (['employee_no' => 'Salary No. / Employee No', 'name' => 'Name'] as $required => $label) {
                    if (!isset($exColumns[$required])) {
                        $this->issue(0, 'error', 'missing_column', $required, __('Required column not found: :column', ['column' => $label]));
                    }
                }
                if ($this->issueCounts) {
                    return $this->finish($report);
                }
                $report['ex_staff_sheet'] = $exReport['sheet'];
                $segments[] = ['grid' => $exGrid, 'header' => $exHeader, 'columns' => $exColumns, 'titles' => $exReport['columns'], 'ex' => true, 'sheet' => (string) $exReport['sheet']];
            }
        }

        $plan = $this->buildPlan($segments, $companyId, $createMasters, $report);
        $this->currentSheet = (string) $report['sheet'];
        $report['summary'] = $plan['summary'];
        $report['new_masters'] = $plan['new_masters_list'];

        $hasErrors = ($this->issueCounts['error'] ?? 0) > 0;
        if ($commit && !$hasErrors) {
            DB::transaction(function () use ($plan, $companyId, $actor) {
                $this->apply($plan, $companyId, $actor);
            });
            $report['committed'] = true;
        }

        return $this->finish($report);
    }

    // ------------------------------------------------------------ reading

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
        $this->issues[] = ['sheet' => $this->currentSheet, 'row' => $row, 'severity' => $severity, 'type' => $type, 'field' => $field, 'message' => $message];
        $this->issueCounts[$severity] = ($this->issueCounts[$severity] ?? 0) + 1;
    }

    /** Largest workbook (sum of uncompressed parts) and number of parts we are willing to open. */
    private const MAX_UNCOMPRESSED_BYTES = 52428800;
    private const MAX_ZIP_ENTRIES = 300;

    /** @return array|null the grid; [] when $exStaff and the workbook has no "Cancelled" sheet; null on error (issue recorded) */
    private function readGrid(string $path, array &$report, bool $exStaff = false): ?array
    {
        // A small .xlsx can unpack to gigabytes: look at the zip index before PhpSpreadsheet opens anything.
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('not a zip');
        }
        $total = 0;
        if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
            $total = PHP_INT_MAX;
        }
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
        $names = $reader->listWorksheetNames($path);
        if ($exStaff) {
            $sheetName = null;
            foreach ($names as $candidate) {
                if ($this->norm($candidate) === $this->norm(self::EX_STAFF_SHEET)) {
                    $sheetName = $candidate;
                }
            }
            if ($sheetName === null) {
                return [];
            }
        } else {
            $sheetName = in_array('Master List', $names, true) ? 'Master List' : ($names[0] ?? null);
        }
        if ($sheetName === null) {
            throw new \RuntimeException('no sheet');
        }
        $reader->setLoadSheetsOnly([$sheetName]);
        $reader->setReadFilter(new class (self::MAX_ROWS + 20) implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter {
            public function __construct(private int $maxRow)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow + 1;
            }
        });
        $book = $reader->load($path);
        $sheet = $book->getSheet(0);
        $report['sheet'] = $sheet->getTitle();
        // The row filter cut the sheet at MAX_ROWS + 20; anything below that line means the file is too long.
        $grid = $sheet->toArray(null, false, false, false);
        // Formulas are never calculated: the value Excel saved with the formula is used.
        foreach ($grid as $r => $row) {
            foreach ($row as $c => $value) {
                if (is_string($value) && str_starts_with($value, '=')) {
                    $grid[$r][$c] = $sheet->getCell([$c + 1, $r + 1])->getOldCalculatedValue();
                }
            }
        }
        $book->disconnectWorksheets();
        if ($exStaff && !array_filter($grid, fn ($row) => array_filter($row, fn ($v) => $v !== null && trim((string) $v) !== ''))) {
            return []; // an empty "Cancelled" sheet is nothing to import
        }
        if (count($grid) > self::MAX_ROWS + 20) {
            $this->issue(0, 'error', 'too_many_rows', null, __('The sheet has more than :max rows.', ['max' => self::MAX_ROWS]));

            return null;
        }

        return $grid;
    }

    private function norm(mixed $text): string
    {
        $text = mb_strtolower(trim((string) $text));

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
    }

    /** @return array{0:int, 1:?array<string,int>} header row index and field => column index */
    private function locateColumns(array $grid, array &$report): array
    {
        $known = [];
        foreach (self::FIELDS as [$aliases]) {
            foreach ($aliases as $alias) {
                $known[$this->norm($alias)] = true;
            }
        }
        // The header row is the one among the first 15 that matches the most known titles (group rows match only a few).
        $headerIndex = null;
        $best = 2;
        for ($r = 0; $r < min(15, count($grid)); $r++) {
            $hits = 0;
            foreach ($grid[$r] as $cell) {
                if ($cell !== null && isset($known[$this->norm($cell)])) {
                    $hits++;
                }
            }
            if ($hits > $best) {
                $headerIndex = $r;
                $best = $hits;
            }
        }
        if ($headerIndex === null) {
            $this->issue(0, 'error', 'missing_column', null, __('No header row with English column titles was found in the first 15 rows.'));

            return [0, null];
        }
        $report['header_row'] = $headerIndex + 1;

        $titles = array_map(fn ($c) => $this->norm($c), $grid[$headerIndex]);
        // Group title of each column: nearest row above the header with Latin text, carried to the right.
        $groups = array_fill(0, count($titles), '');
        for ($r = $headerIndex - 1; $r >= max(0, $headerIndex - 3); $r--) {
            $current = '';
            $row = [];
            foreach ($grid[$r] as $c => $cell) {
                if ($cell !== null && trim((string) $cell) !== '' && preg_match('/[A-Za-z]/', (string) $cell)) {
                    $current = trim((string) $cell);
                }
                $row[$c] = $current;
            }
            if (array_filter($row)) {
                foreach ($row as $c => $g) {
                    $groups[$c] = $g;
                }
                break;
            }
        }

        $columns = [];
        $claimed = [];
        $order = array_keys(self::FIELDS);
        usort($order, fn ($a, $b) => (self::FIELDS[$b][1] !== null) <=> (self::FIELDS[$a][1] !== null)); // grouped fields first
        foreach ($order as $field) {
            [$aliases, $groupRegex] = self::FIELDS[$field];
            foreach ($aliases as $alias) {
                $alias = $this->norm($alias);
                $candidates = array_keys(array_filter($titles, fn ($t, $i) => $t === $alias && !isset($claimed[$i]), ARRAY_FILTER_USE_BOTH));
                if ($groupRegex !== null) {
                    $match = array_values(array_filter($candidates, fn ($i) => preg_match($groupRegex, $groups[$i])));
                    // Without a matching group title only a specific title (not the first, generic one such as "Status", "Date",
                    // "Type") may be used, so a plain "Status" column can never become the COVID status.
                    $candidates = $match ?: ($alias === $this->norm($aliases[0]) ? [] : array_values(array_filter($candidates, fn ($i) => $groups[$i] === '')));
                }
                if ($candidates) {
                    $columns[$field] = $candidates[0];
                    $claimed[$candidates[0]] = true;
                    $report['columns'][$field] = trim((string) $grid[$headerIndex][$candidates[0]]);
                    break;
                }
            }
        }

        return [$headerIndex, $columns];
    }

    // ------------------------------------------------------------ analysis

    private function buildPlan(array $segments, int $cid, bool $createMasters, array &$report): array
    {
        // Lookups of what already exists in this company.
        $masters = [];
        foreach (HrMaster::forCompany($cid)->get(['id', 'type', 'name_en']) as $m) {
            $masters[$m->type][mb_strtolower(trim($m->name_en))] = $m->id;
        }
        $establishments = HrEstablishment::forCompany($cid)->get(['id', 'name_en', 'computer_card_number']);
        $estByCard = $establishments->filter(fn ($e) => $e->computer_card_number)->keyBy(fn ($e) => mb_strtolower(trim($e->computer_card_number)));
        $estByName = $establishments->keyBy(fn ($e) => mb_strtolower(trim($e->name_en)));
        $departments = Department::where('created_by', $cid)->pluck('id', 'department_name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id])->all();
        $branches = Branch::where('created_by', $cid)->pluck('id', 'branch_name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id])->all();
        $existing = Employee::where('created_by', $cid)->get(['id', 'employee_id', 'user_id'])->groupBy(fn ($e) => mb_strtolower(trim($e->employee_id)));
        $fileEmails = [];
        foreach ($segments as $segment) {
            if (isset($segment['columns']['email'])) {
                for ($i = $segment['header'] + 1; $i < count($segment['grid']); $i++) {
                    $e = $this->str($segment['grid'][$i][$segment['columns']['email']] ?? null);
                    if ($e !== null) {
                        $fileEmails[] = mb_strtolower($e);
                    }
                }
            }
        }
        $existingEmails = [];
        foreach (array_chunk(array_unique($fileEmails), 500) as $chunk) {
            foreach (User::whereIn('email', $chunk)->get(['id', 'email', 'created_by', 'type']) as $u) {
                $existingEmails[mb_strtolower($u->email)] = ['id' => $u->id, 'own' => (int) $u->created_by === $cid || (int) $u->id === $cid];
            }
        }
        // Users behind existing employees: a user who can sign in is never changed by an import.
        $existingUsers = User::whereIn('id', $existing->flatten(1)->pluck('user_id')->filter()->unique()->all())->get(['id', 'name', 'email', 'is_enable_login'])->keyBy('id');
        $employeeNames = DB::table('employees as e')->join('users as u', 'u.id', '=', 'e.user_id')->where('e.created_by', $cid)
            ->pluck('e.employee_id', 'u.name')->mapWithKeys(fn ($no, $n) => [mb_strtolower(trim($n)) => $no])->all();

        $newMasters = [];
        $newEstablishments = [];
        $newDepartments = [];
        $newBranches = [];
        $records = [];
        $seenNo = [];
        $seenNoSheet = [];
        $seenEmail = [];
        $blank = fn ($v) => $v === null || (is_string($v) && trim($v) === '');

        foreach ($segments as $segment) {
        $grid = $segment['grid'];
        $headerIndex = $segment['header'];
        $columns = $segment['columns'];
        $isEx = $segment['ex'];
        $this->currentSheet = $segment['sheet'];
        $cell = fn (array $row, string $field) => isset($columns[$field]) ? ($row[$columns[$field]] ?? null) : null;

        for ($i = $headerIndex + 1; $i < count($grid); $i++) {
            $row = $grid[$i];
            $rowNo = $i + 1;
            if (!array_filter($row, fn ($v) => !$blank($v))) {
                continue;
            }
            // Arabic sub-header right under the English header.
            if ($i === $headerIndex + 1 && preg_match('/\p{Arabic}/u', (string) $cell($row, 'employee_no') . (string) $cell($row, 'name'))) {
                continue;
            }

            $rec = ['row' => $rowNo, 'ex_staff' => $isEx];
            $rec['employee_no'] = $this->str($cell($row, 'employee_no'));
            $rec['name'] = $this->str($cell($row, 'name'));
            // Rows with no number, no name and no file number are leftovers (formulas, formatting), not people.
            if ($rec['employee_no'] === null && $rec['name'] === null && $this->str($cell($row, 'file_no')) === null) {
                continue;
            }
            if ($rec['employee_no'] === null) {
                $this->issue($rowNo, 'error', 'missing_employee_no', 'employee_no', __('The employee number is missing.'));
                continue;
            }
            $key = mb_strtolower($rec['employee_no']);
            if (isset($seenNo[$key])) {
                $this->issue($rowNo, 'error', 'duplicate_employee', 'employee_no', $seenNoSheet[$key] === $segment['sheet']
                    ? __('Employee number :no appears again (first on row :row).', ['no' => $rec['employee_no'], 'row' => $seenNo[$key]])
                    : __('Employee number :no is on both the sheet ":first" (row :row) and the sheet ":second".', ['no' => $rec['employee_no'], 'first' => $seenNoSheet[$key], 'row' => $seenNo[$key], 'second' => $segment['sheet']]));
                continue;
            }
            $seenNo[$key] = $rowNo;
            $seenNoSheet[$key] = $segment['sheet'];
            $found = $existing[$key] ?? collect();
            if ($found->count() > 1) {
                $this->issue($rowNo, 'error', 'duplicate_employee', 'employee_no', __('Employee number :no exists more than once in the company.', ['no' => $rec['employee_no']]));
                continue;
            }
            $rec['existing_id'] = $found->first()?->id;
            $rec['existing_user_id'] = $found->first()?->user_id;
            $linked = $rec['existing_user_id'] ? ($existingUsers[$rec['existing_user_id']] ?? null) : null;
            $rec['user_locked'] = $linked && $linked->is_enable_login && !EmployeeProvisioner::isPlaceholder($linked->email);
            if ($rec['name'] === null) {
                $this->issue($rowNo, 'error', 'missing_name', 'name', __('The name is missing.'));
            }

            // text
            foreach (['name_ar', 'file_no', 'education', 'exit_permission', 'notes', 'air_destination', 'covid_vaccine', 'health_card_type', 'health_card_no', 'passport_no', 'sponsor', 'computer_card', 'superior', 'mobile'] as $f) {
                $rec[$f] = $this->str($cell($row, $f));
            }
            $rec['salary_no'] = $this->str($cell($row, 'employee_no'));
            $rec['qid'] = $this->str($cell($row, 'qid'));
            if ($rec['qid'] !== null && mb_strlen($rec['qid']) > 11) {
                $this->issue($rowNo, 'error', 'invalid_value', 'qid', __('The ID number is longer than 11 characters.'));
            }
            $rec['annual_leave_days'] = null;
            if (!$blank($cell($row, 'annual_leave_days'))) {
                $v = $this->number($cell($row, 'annual_leave_days'), $bad);
                if ($bad || $v === null || $v < 0 || $v > 365) {
                    $this->issue($rowNo, 'error', 'bad_number', 'annual_leave_days', __('Annual leave days must be a number between 0 and 365.'));
                } else {
                    $rec['annual_leave_days'] = (int) $v;
                }
            }

            // gender
            $rec['gender'] = null;
            if (($g = $this->str($cell($row, 'gender'))) !== null) {
                $gl = mb_strtolower($g);
                if (in_array($gl, ['male', 'm'], true)) {
                    $rec['gender'] = 'Male';
                } elseif (in_array($gl, ['female', 'f'], true)) {
                    $rec['gender'] = 'Female';
                } else {
                    $this->issue($rowNo, 'error', 'invalid_value', 'gender', __('Gender must be Male or Female (found: :v).', ['v' => $g]));
                }
            }
            // status
            $rec['status'] = null;
            if ($isEx) {
                // Ex-staff: the profile status is what the exit import will set (cancelled / transferred), spelled the same way.
                $s = $this->str($cell($row, 'status'));
                $rec['status'] = $s !== null ? ExitImportService::finalStatus($s) : null;
                if ($rec['status'] === null) {
                    $this->issue($rowNo, 'error', 'invalid_value', 'status', __('Unknown status: :v', ['v' => $s ?? '']));
                }
            } elseif (($s = $this->str($cell($row, 'status'))) !== null) {
                $rec['status'] = self::STATUS_MAP[$this->norm($s)] ?? null;
                if ($rec['status'] === null) {
                    $this->issue($rowNo, 'error', 'invalid_value', 'status', __('Unknown status: :v', ['v' => $s]));
                }
            }
            // dates
            foreach (['dob', 'joining_date', 'qid_expiry', 'work_permit_expiry', 'passport_expiry', 'last_vacation', 'last_rejoin', 'last_contract_date', 'last_increment_date',
                'health_card_expiry', 'driving_expiry', 'health_cert_expiry', 'covid_expiry', 'covid_dose_1', 'covid_dose_2', 'covid_dose_3', 'covid_booster', 'review_date'] as $f) {
                $rec[$f] = $this->date($cell($row, $f), $bad);
                if ($bad) {
                    $this->issue($rowNo, 'error', 'bad_date', $f, __('Not a valid date in column ":col": :v', ['col' => $segment['titles'][$f] ?? $f, 'v' => (string) $cell($row, $f)]));
                }
            }
            // money
            foreach (['basic_salary', 'accommodation', 'transport', 'other_allowance', 'mobile_allowance', 'total_salary', 'contract_salary', 'old_salary', 'increment_amount', 'review_percentage'] as $f) {
                $rec[$f] = $this->number($cell($row, $f), $bad);
                if (!$bad && $rec[$f] !== null && ($rec[$f] < 0 || $rec[$f] > ($f === 'basic_salary' ? 99999999 : 9999999999))) {
                    $bad = true;
                }
                if ($bad) {
                    $this->issue($rowNo, 'error', 'bad_number', $f, __('Not a valid number in column ":col": :v', ['col' => $segment['titles'][$f] ?? $f, 'v' => (string) $cell($row, $f)]));
                }
            }
            $rec['review_rating'] = $this->str($cell($row, 'review_rating'));
            $rec['covid_status'] = $this->str($cell($row, 'covid_status'));
            $rec['nda'] = $this->bool($cell($row, 'nda'));
            $rec['air_per_contract_text'] = $this->str($cell($row, 'air_per_contract'));
            $rec['air_per_contract'] = $rec['air_per_contract_text'] === null ? null : !in_array(mb_strtolower($rec['air_per_contract_text']), ['no', 'n', 'false', '0'], true);

            // salary-sum check (warning)
            $parts = ['basic_salary', 'accommodation', 'transport', 'other_allowance', 'mobile_allowance'];
            if ($rec['total_salary'] !== null && array_filter($parts, fn ($p) => $rec[$p] !== null)) {
                $sum = round(array_sum(array_map(fn ($p) => (float) $rec[$p], $parts)), 2);
                if (abs($sum - (float) $rec['total_salary']) > 0.01) {
                    $this->issue($rowNo, 'warning', 'salary_mismatch', 'total_salary', __('The total (:total) does not equal the sum of the salary parts (:sum).', ['total' => $rec['total_salary'], 'sum' => $sum]));
                }
            }

            // email
            $rec['email'] = $this->str($cell($row, 'email'));
            if ($rec['user_locked'] && ($rec['email'] !== null || $rec['name'] !== null || $this->str($cell($row, 'mobile')) !== null)) {
                $this->issue($rowNo, 'warning', 'user_not_updated', 'email', __('This employee can sign in: name, email and mobile from the file are ignored.'));
                $rec['email'] = null;
            }
            if ($rec['email'] !== null) {
                $el = mb_strtolower($rec['email']);
                if (!filter_var($rec['email'], FILTER_VALIDATE_EMAIL)) {
                    $this->issue($rowNo, 'error', 'invalid_value', 'email', __('Not a valid email address: :v', ['v' => $rec['email']]));
                } elseif (isset($seenEmail[$el])) {
                    // Not a blocker: this employee gets the placeholder login address (<employee no>@import.local).
                    $this->issue($rowNo, 'warning', 'duplicate_email', 'email', __('The email address :v is also used on :first; this employee (row :row) gets a placeholder login address instead.', [
                        'v' => $rec['email'], 'first' => $seenEmail[$el], 'row' => $rowNo,
                    ]));
                    $rec['email'] = null;
                } elseif (isset($existingEmails[$el]) && $existingEmails[$el]['id'] !== $rec['existing_user_id']) {
                    // Never say who else (outside this company) uses an address.
                    $this->issue($rowNo, 'warning', 'duplicate_email', 'email', $existingEmails[$el]['own']
                        ? __('The email address :v is already used by another user; this employee gets a placeholder login address instead.', ['v' => $rec['email']])
                        : __('This email address cannot be used; this employee gets a placeholder login address instead.'));
                    $rec['email'] = null;
                } else {
                    $seenEmail[$el] = $isEx ? __('row :row of the sheet ":sheet"', ['row' => $rowNo, 'sheet' => $segment['sheet']]) : __('row :row', ['row' => $rowNo]);
                }
            }

            // masters
            foreach (self::MASTER_FIELDS as $f => $type) {
                $name = $this->str($cell($row, $f));
                $rec[$f] = $name;
                if ($name === null) {
                    continue;
                }
                $lower = mb_strtolower($name);
                if (isset($masters[$type][$lower])) {
                    continue;
                }
                if (!$createMasters) {
                    $this->issue($rowNo, 'error', 'unknown_master', $f, __('Unknown :type: :v', ['type' => str_replace('_', ' ', $type), 'v' => $name]));
                } else {
                    $newMasters[$type][$lower] = $name;
                }
            }
            foreach (['department', 'branch'] as $f) {
                $name = $this->str($cell($row, $f));
                $rec[$f] = $name;
                if ($name === null) {
                    continue;
                }
                $lower = mb_strtolower($name);
                if (isset(($f === 'department' ? $departments : $branches)[$lower])) {
                    continue;
                }
                if (!$createMasters) {
                    $this->issue($rowNo, 'error', 'unknown_master', $f, __('Unknown :type: :v', ['type' => $f, 'v' => $name]));
                } elseif ($f === 'department') {
                    $newDepartments[$lower] = $name;
                } else {
                    $newBranches[$lower] = $name;
                }
            }

            // establishment: by computer card number, else by sponsor name
            $rec['establishment_key'] = null;
            if ($rec['computer_card'] !== null || $rec['sponsor'] !== null) {
                $byCard = $rec['computer_card'] !== null ? ($estByCard[mb_strtolower($rec['computer_card'])] ?? null) : null;
                $byName = $rec['sponsor'] !== null ? ($estByName[mb_strtolower($rec['sponsor'])] ?? null) : null;
                if ($byCard || $byName) {
                    $rec['establishment_id'] = ($byCard ?? $byName)->id;
                } else {
                    $name = $rec['sponsor'] ?? ('Establishment ' . $rec['computer_card']);
                    $k = mb_strtolower($rec['computer_card'] ?? $name);
                    if (!$createMasters) {
                        $this->issue($rowNo, 'error', 'unknown_master', 'establishment', __('Unknown establishment: :v', ['v' => $name]));
                    } else {
                        $newEstablishments[$k] ??= ['name_en' => $name, 'computer_card_number' => $rec['computer_card'], 'sponsor_name' => $rec['sponsor']];
                    }
                    $rec['establishment_key'] = $k;
                }
            }

            // passport location -> custody movement (only for employees without movements)
            $rec['passport_holder'] = null;
            if (($loc = $this->str($cell($row, 'passport_location'))) !== null) {
                [$rec['passport_action'], $rec['passport_holder']] = $this->passportHolder($loc);
                $rec['passport_location_text'] = $loc;
                if ($rec['passport_holder'] === 'other' && !preg_match('/^(other|others)$/i', $loc)) {
                    $this->issue($rowNo, 'warning', 'unmapped_passport_location', 'passport_location', __('Passport location ":v" is not a known holder; recorded as "other".', ['v' => $loc]));
                }
            }

            $records[] = $rec;
        }
        } // segments

        // superior resolution (by name or employee number, against the file and the company)
        $fileNames = [];
        foreach ($records as $rec) {
            if ($rec['name'] !== null) {
                $fileNames[mb_strtolower($rec['name'])] = $rec['employee_no'];
            }
        }
        $allNames = $fileNames + $employeeNames;
        foreach ($records as &$rec) {
            $rec['superior_no'] = null;
            if ($rec['superior'] !== null) {
                $rec['superior_no'] = $this->matchSuperior($rec['superior'], $allNames, $seenNo, $existing);
                if ($rec['superior_no'] === null) {
                    $this->issue($rec['row'], 'warning', 'unknown_superior', 'superior', __('Superior not found: :v', ['v' => $rec['superior']]));
                }
            }
        }
        unset($rec);

        // plan numbers
        $this->currentSheet = $segments[0]['sheet'];
        $active = array_filter($records, fn ($r) => !$r['ex_staff']);
        $exStaff = array_filter($records, fn ($r) => $r['ex_staff']);
        $newEmployees = count(array_filter($active, fn ($r) => !$r['existing_id']));
        $newExStaff = count(array_filter($exStaff, fn ($r) => !$r['existing_id']));
        $newUsers = count(array_filter($records, fn ($r) => !$r['existing_user_id']));
        $seats = EmployeeProvisioner::seatsLeft($cid);
        if ($seats !== null && $newUsers > $seats) {
            $this->issue(0, 'error', 'user_limit', null, __('The import needs :need new users but the plan has :left left.', ['need' => $newUsers, 'left' => $seats]));
        }

        $docCount = 0;
        foreach ($records as $rec) {
            $docCount += count($this->documentsFor($rec));
        }
        $list = [];
        foreach ($newMasters as $type => $names) {
            foreach ($names as $name) {
                $list[] = ['type' => $type, 'name' => $name];
            }
        }
        foreach ($newDepartments as $name) {
            $list[] = ['type' => 'department', 'name' => $name];
        }
        foreach ($newBranches as $name) {
            $list[] = ['type' => 'branch', 'name' => $name];
        }
        foreach ($newEstablishments as $e) {
            $list[] = ['type' => 'establishment', 'name' => $e['name_en']];
        }

        return [
            'records' => $records,
            'new_masters' => $newMasters,
            'new_establishments' => $newEstablishments,
            'new_departments' => $newDepartments,
            'new_branches' => $newBranches,
            'new_masters_list' => $list,
            'summary' => [
                'rows' => count($active),
                'employees_new' => $newEmployees,
                'employees_updated' => count($active) - $newEmployees,
                'ex_staff_rows' => count($exStaff),
                'ex_staff_new' => $newExStaff,
                'ex_staff_updated' => count($exStaff) - $newExStaff,
                'users_new' => $newUsers,
                'documents' => $docCount,
                'masters_new' => array_sum(array_map('count', $newMasters)),
                'establishments_new' => count($newEstablishments),
                'departments_new' => count($newDepartments),
                'branches_new' => count($newBranches),
            ],
        ];
    }

    private function matchSuperior(string $text, array $names, array $seenNo, $existing): ?string
    {
        $t = mb_strtolower(trim($text));
        if (isset($names[$t])) {
            return $names[$t];
        }
        if (isset($seenNo[$t]) || isset($existing[$t])) {
            return $text;
        }
        $best = null;
        foreach ($names as $name => $no) {
            if (mb_strlen($name) >= 3 && str_ends_with($t, ' ' . $name) && ($best === null || mb_strlen($name) > mb_strlen($best[0]))) {
                $best = [$name, $no];
            }
        }

        return $best[1] ?? null;
    }

    /** @return array{0:string,1:string} action, holder */
    private function passportHolder(string $text): array
    {
        $t = $this->norm($text);
        return match (true) {
            in_array($t, ['in', 'safe', 'hr safe', 'hr', 'office', 'company', 'with company', 'in safe'], true) => ['in', 'hr_safe'],
            in_array($t, ['out', 'employee', 'with employee', 'staff'], true) => ['out', 'employee'],
            $t === 'pro' => ['out', 'pro'],
            $t === 'embassy' => ['out', 'embassy'],
            $t === 'sponsor' => ['out', 'sponsor'],
            default => ['out', 'other'],
        };
    }

    /** @return array<int, array{code:string, number:?string, issue_date:?string, expiry_date:?string, meta:?array}> */
    private function documentsFor(array $rec): array
    {
        $docs = [];
        $add = function (string $code, ?string $number, ?string $expiry, ?array $meta = null) use (&$docs) {
            $meta = $meta ? array_filter($meta, fn ($v) => $v !== null && $v !== '') : null;
            if ($number !== null || $expiry !== null || $meta) {
                $docs[] = ['code' => $code, 'number' => $number, 'issue_date' => null, 'expiry_date' => $expiry, 'meta' => $meta ?: null];
            }
        };
        $add('qid', $rec['qid'], $rec['qid_expiry']);
        $add('work_permit', null, $rec['work_permit_expiry']);
        $add('passport', $rec['passport_no'], $rec['passport_expiry']);
        $add('health_card', $rec['health_card_no'], $rec['health_card_expiry'], ['card_type' => $rec['health_card_type']]);
        $add('driving_licence', null, $rec['driving_expiry']);
        $add('health_certificate', null, $rec['health_cert_expiry']);
        $add('covid_vaccination', null, $rec['covid_expiry'], [
            'status' => $rec['covid_status'], 'vaccine' => $rec['covid_vaccine'], 'dose_1' => $rec['covid_dose_1'], 'dose_2' => $rec['covid_dose_2'],
            'dose_3' => $rec['covid_dose_3'], 'booster' => $rec['covid_booster'],
        ]);

        return $docs;
    }

    // -------------------------------------------------------------- commit

    private function apply(array $plan, int $cid, ?User $actor): void
    {
        $creator = $actor?->id ?? $cid;
        // One import per company at a time.
        DB::table('users')->where('id', $cid)->lockForUpdate()->first();
        DocumentTypeSeeder::seedForCompany($cid);

        // 1. masters
        $masterIds = [];
        foreach (HrMaster::forCompany($cid)->get(['id', 'type', 'name_en']) as $m) {
            $masterIds[$m->type][mb_strtolower(trim($m->name_en))] = $m->id;
        }
        foreach ($plan['new_masters'] as $type => $names) {
            foreach ($names as $lower => $name) {
                $masterIds[$type][$lower] = HrMaster::createForCompany($cid, ['type' => $type, 'name_en' => $name, 'is_active' => true], $creator)->id;
            }
        }
        // establishments
        $estIds = [];
        foreach ($plan['new_establishments'] as $key => $e) {
            $estIds[$key] = HrEstablishment::createForCompany($cid, $e + ['is_active' => true], $creator)->id;
        }
        // departments and branches (Hrm)
        $branchIds = Branch::where('created_by', $cid)->pluck('id', 'branch_name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id])->all();
        foreach ($plan['new_branches'] as $lower => $name) {
            $b = new Branch();
            $b->branch_name = $name;
            $b->creator_id = $creator;
            $b->created_by = $cid;
            $b->save();
            $branchIds[$lower] = $b->id;
        }
        $deptIds = Department::where('created_by', $cid)->pluck('id', 'department_name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id])->all();
        foreach ($plan['new_departments'] as $lower => $name) {
            $branchId = $branchIds ? reset($branchIds) : null;
            if ($branchId === null) {
                $b = new Branch();
                $b->branch_name = 'Main';
                $b->creator_id = $creator;
                $b->created_by = $cid;
                $b->save();
                $branchId = $branchIds['main'] = $b->id;
            }
            $d = new Department();
            $d->department_name = $name;
            $d->branch_id = $branchId;
            $d->creator_id = $creator;
            $d->created_by = $cid;
            $d->save();
            $deptIds[$lower] = $d->id;
        }
        $estByCardOrName = HrEstablishment::forCompany($cid)->get(['id', 'name_en', 'computer_card_number']);
        $estLookup = function (array $rec) use ($estIds, $estByCardOrName) {
            if (!empty($rec['establishment_id'])) {
                return $rec['establishment_id'];
            }

            return $rec['establishment_key'] !== null ? ($estIds[$rec['establishment_key']] ?? null) : null;
        };
        $masterId = fn (string $type, ?string $name) => $name === null ? null : ($masterIds[$type][mb_strtolower($name)] ?? null);

        // 2. employees, users, profiles
        $employeeIds = [];
        foreach ($plan['records'] as $rec) {
            $employee = $rec['existing_id'] ? Employee::where('created_by', $cid)->lockForUpdate()->find($rec['existing_id']) : new Employee();
            if (!$rec['existing_id']) {
                $employee->employee_id = $rec['employee_no'];
                $employee->creator_id = $creator;
                $employee->created_by = $cid;
            }
            foreach ([
                'gender' => $rec['gender'], 'date_of_birth' => $rec['dob'], 'date_of_joining' => $rec['joining_date'], 'qid_number' => $rec['qid'],
                'basic_salary' => $rec['basic_salary'],
                'department_id' => $rec['department'] ? ($deptIds[mb_strtolower($rec['department'])] ?? null) : null,
                'branch_id' => $rec['branch'] ? ($branchIds[mb_strtolower($rec['branch'])] ?? null) : null,
            ] as $field => $value) {
                if ($value === null || ($field === 'basic_salary' && $employee->exists && abs((float) $employee->basic_salary - (float) $value) < 0.005)) {
                    continue; // nothing to say, or the same amount (the column is a string like "5000.00")
                }
                $employee->{$field} = $value;
            }
            $employeeChanges = [];
            foreach (array_diff_key($employee->getDirty(), array_flip(['created_by', 'creator_id', 'user_id'])) as $field => $new) {
                $employeeChanges[$field] = [$employee->exists ? $employee->getOriginal($field) : null, $new];
            }
            if (!$employee->user_id) {
                $user = EmployeeProvisioner::createLoginDisabledUser($cid, $rec['name'] ?? $rec['employee_no'], $rec['employee_no'], $rec['email'], $rec['mobile'], $creator);
                $employee->user_id = $user->id;
            } elseif ($rec['name'] !== null || $rec['email'] !== null || $rec['mobile'] !== null) {
                // Only a login-disabled (or placeholder-address) user may be renamed or re-addressed by an import.
                $user = User::where('created_by', $cid)->find($employee->user_id);
                if ($user && (!$user->is_enable_login || EmployeeProvisioner::isPlaceholder($user->email))) {
                    $oldEmail = $user->email;
                    $user->name = $rec['name'] ?? $user->name;
                    $user->email = $rec['email'] ?? $user->email;
                    $user->mobile_no = $rec['mobile'] ?? $user->mobile_no;
                    $user->save();
                    if ($oldEmail !== $user->email) {
                        AuditLogger::record(User::class, $user->id, $cid, $employee->id, ['email' => [$oldEmail, $user->email]], ['email']);
                    }
                }
            }
            $employee->save();
            if ($employeeChanges) {
                AuditLogger::record(Employee::class, $employee->id, $cid, $employee->id, $employeeChanges, AuditLogger::EMPLOYEE_SENSITIVE);
            }
            $employeeIds[mb_strtolower($rec['employee_no'])] = $employee->id;

            $total = null;
            $attributes = array_filter([
                'name_ar' => $rec['name_ar'], 'file_no' => $rec['file_no'], 'salary_no' => $rec['salary_no'], 'status' => $rec['status'],
                'exit_permission' => $rec['exit_permission'], 'notes' => $rec['notes'],
                'grade_id' => $masterId('grade', $rec['grade']), 'nationality_id' => $masterId('nationality', $rec['nationality']),
                'job_title_id' => $masterId('job_title', $rec['job_title']), 'id_profession_id' => $masterId('id_profession', $rec['id_profession']),
                'work_location_id' => $masterId('work_location', $rec['work_location']), 'establishment_id' => $estLookup($rec),
                'accommodation_allowance' => $rec['accommodation'], 'transport_allowance' => $rec['transport'],
                'other_allowance' => $rec['other_allowance'], 'mobile_allowance' => $rec['mobile_allowance'],
                'contract_salary' => $rec['contract_salary'], 'last_contract_date' => $rec['last_contract_date'], 'old_salary' => $rec['old_salary'],
                'last_increment_date' => $rec['last_increment_date'], 'increment_amount' => $rec['increment_amount'],
                'education' => $rec['education'], 'nda_date' => null, 'last_vacation_date' => $rec['last_vacation'], 'last_rejoin_date' => $rec['last_rejoin'],
                'annual_leave_days' => $rec['annual_leave_days'], 'air_ticket_destination' => $rec['air_destination'],
            ], fn ($v) => $v !== null);
            if ($rec['nda'] !== null) {
                $attributes['nda_signed'] = $rec['nda'];
            }
            if ($rec['air_per_contract'] !== null) {
                $attributes['air_ticket_as_per_contract'] = $rec['air_per_contract'];
            }
            if ($rec['contract_salary'] !== null) {
                $parts = (float) ($rec['basic_salary'] ?? $employee->basic_salary) + (float) $rec['accommodation'] + (float) $rec['transport'] + (float) $rec['other_allowance'] + (float) $rec['mobile_allowance'];
                $attributes['salary_as_per_contract'] = abs($parts - (float) $rec['contract_salary']) <= 0.01;
            }
            $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $employee->id)->first();
            if ($profile) {
                $profile->update($attributes);
            } else {
                $profile = HrEmployeeProfile::createForCompany($cid, ['employee_id' => $employee->id] + $attributes, $creator);
            }

            // 3. documents (one current row per employee and type; this runs inside the company import lock)
            foreach ($this->documentsFor($rec) as $doc) {
                $this->saveDocument($cid, $employee->id, $doc, $creator);
            }

            // 4. salary history and performance review
            $this->saveSalaryHistory($cid, $employee, $rec, $creator);
            if ($rec['review_date'] !== null && ($rec['review_percentage'] !== null || $rec['review_rating'] !== null)) {
                $score = $rec['review_percentage'] !== null ? ($rec['review_percentage'] <= 1 ? $rec['review_percentage'] * 100 : $rec['review_percentage']) : null;
                $review = HrPerformanceReview::forCompany($cid)->where('employee_id', $employee->id)->where('review_date', $rec['review_date'])->where('period_label', '')->first();
                $values = ['score' => $score !== null ? round(min(100, max(0, $score)), 2) : null, 'rating' => $rec['review_rating']];
                if ($review) {
                    $review->update($values);
                } else {
                    HrPerformanceReview::createForCompany($cid, $values + ['employee_id' => $employee->id, 'review_date' => $rec['review_date'], 'period_label' => ''], $creator);
                }
            }

            // passport custody: only the first time
            if ($rec['passport_holder'] !== null && !HrPassportMovement::forCompany($cid)->where('employee_id', $employee->id)->exists()) {
                $passport = HrDocument::forCompany($cid)->where('employee_id', $employee->id)->where('is_current', true)
                    ->whereIn('document_type_id', HrDocumentType::forCompany($cid)->where('code', 'passport')->pluck('id'))->first();
                HrPassportMovement::createForCompany($cid, [
                    'employee_id' => $employee->id, 'document_id' => $passport?->id, 'action' => $rec['passport_action'], 'holder' => $rec['passport_holder'],
                    'moved_at' => now(), 'handled_by' => $actor?->id, 'reason' => 'Imported', 'notes' => $rec['passport_location_text'] ?? null,
                ], $creator);
            }
        }

        // 5. superiors (after every employee exists)
        foreach ($plan['records'] as $rec) {
            if ($rec['superior_no'] === null) {
                continue;
            }
            $superiorId = $employeeIds[mb_strtolower($rec['superior_no'])]
                ?? Employee::where('created_by', $cid)->where('employee_id', $rec['superior_no'])->value('id');
            $employeeId = $employeeIds[mb_strtolower($rec['employee_no'])];
            if ($superiorId && $superiorId !== $employeeId) {
                $profile = HrEmployeeProfile::forCompany($cid)->where('employee_id', $employeeId)->first();
                if ($profile && (int) $profile->superior_employee_id !== (int) $superiorId) {
                    $profile->update(['superior_employee_id' => $superiorId]);
                }
            }
        }
    }

    private function saveDocument(int $cid, int $employeeId, array $doc, int $creator): void
    {
        $typeId = HrDocumentType::forCompany($cid)->where('code', $doc['code'])->value('id');
        if (!$typeId) {
            return;
        }
        $current = HrDocument::forCompany($cid)->where('employee_id', $employeeId)->where('document_type_id', $typeId)->where('is_current', true)->first();
        $nextVersion = fn () => (int) HrDocument::forCompany($cid)->where('employee_id', $employeeId)->where('document_type_id', $typeId)->max('version') + 1;

        if (!$current) {
            HrDocument::createForCompany($cid, [
                'employee_id' => $employeeId, 'document_type_id' => $typeId, 'number' => $doc['number'], 'expiry_date' => $doc['expiry_date'],
                'meta' => $doc['meta'], 'version' => $nextVersion(), 'is_current' => true,
            ], $creator);

            return;
        }
        $same = ($doc['number'] === null || $doc['number'] === $current->number)
            && ($doc['expiry_date'] === null || $doc['expiry_date'] === $current->expiry_date?->format('Y-m-d'))
            && ($doc['meta'] === null || $doc['meta'] == $current->meta);
        if ($same) {
            return;
        }
        $values = array_filter(['number' => $doc['number'], 'expiry_date' => $doc['expiry_date'], 'meta' => $doc['meta']], fn ($v) => $v !== null);
        if ($current->file_path) {
            // A scanned document is never edited in place: the new data becomes a new version.
            $current->update(['is_current' => false]);
            HrDocument::createForCompany($cid, $values + [
                'employee_id' => $employeeId, 'document_type_id' => $typeId, 'number' => $current->number, 'version' => $nextVersion(),
                'is_current' => true, 'supersedes_id' => $current->id,
            ], $creator);
        } else {
            $current->update($values);
        }
    }

    private function saveSalaryHistory(int $cid, Employee $employee, array $rec, int $creator): void
    {
        $parts = ['basic_salary' => (float) ($rec['basic_salary'] ?? $employee->basic_salary), 'accommodation_allowance' => (float) $rec['accommodation'],
            'transport_allowance' => (float) $rec['transport'], 'other_allowance' => (float) $rec['other_allowance'], 'mobile_allowance' => (float) $rec['mobile_allowance']];
        $date = $rec['last_increment_date'] ?? $rec['last_contract_date'] ?? $rec['joining_date'];
        if ($date === null || array_sum($parts) <= 0) {
            return;
        }
        $new = round(array_sum($parts), 2);
        $previous = $rec['old_salary'];
        $increment = $rec['increment_amount'] ?? ($previous !== null ? round($new - $previous, 2) : null);
        $values = $parts + ['previous_total' => $previous, 'new_total' => $new, 'increment_amount' => $increment, 'reason' => 'Imported'];
        $row = HrSalaryHistory::forCompany($cid)->where('employee_id', $employee->id)->where('effective_date', $date)->first();
        if ($row) {
            $row->update($values);
        } else {
            HrSalaryHistory::createForCompany($cid, $values + ['employee_id' => $employee->id, 'effective_date' => $date], $creator);
        }
    }

    // ------------------------------------------------------------- coercion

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
        return in_array(mb_strtolower($v), ['n/a', 'na', 'n.a', '-', '--', '—', 'none', 'nil', 'null', 'not applicable', 'pending', 'tbd', 'not yet', 'under review'], true);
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
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'j M Y', 'd-M-Y', 'j F Y', 'd/m/y'] as $format) {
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

    private function bool(mixed $v): ?bool
    {
        $t = $this->str($v);
        if ($t === null) {
            return null;
        }
        $t = mb_strtolower($t);
        if (in_array($t, ['yes', 'y', 'true', '1', 'signed', 'نعم'], true)) {
            return true;
        }
        if (in_array($t, ['no', 'n', 'false', '0', 'not signed', 'لا'], true)) {
            return false;
        }

        return null;
    }
}
