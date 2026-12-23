<?php

namespace Workdo\HrAdvanced\Services\Import;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Services\Money\LoanLedger;
use Workdo\HrAdvanced\Services\Money\LoanPayrollService;
use Workdo\HrAdvanced\Services\Money\LoanService;

/**
 * Loan history import from the staff workbook, sheet "Loans Record" (name matched ignoring case and spacing).
 * Layout read by header text: a code column (Code / Salary No. ...), "Date" (loan date), "Approved" (amount), optional "Balance", and one
 * column per month titled like "Jan.21" / "Arp.21" / "Mar 2022" (also real dates). "Remarks" columns are ignored.
 *
 * One row = one loan. Each month cell is read as:
 *   a number > 0     the instalment of that month; months up to the current month are PAID (history), later months stay scheduled
 *   text (vacation)  the month was skipped (no deduction), the text is kept as the reason
 *   empty            nothing
 * Start month = the first month with any entry. Monthly instalment = the most common amount. What is still unpaid after the sheet
 * (approved - paid - later months in the sheet) is scheduled in instalments of that size from the month after the last entry (not before
 * this month); the last one is the remainder. Imported loans are marked is_imported and create NO payroll items for past months; the
 * normal payroll hand-off starts for what is still open.
 *
 * Same rules as the other imports: run($commit = false) is the DRY RUN (nothing saved); run(true) analyses again and, only when there is
 * no error, saves everything in one transaction. Re-import is safe: (employee, start month, approved amount) already present is skipped (warning).
 * Errors: unreadable_file, missing_column, too_many_rows, unknown_employee, invalid_value (approved), bad_date, no_instalments, overpaid,
 * balance_mismatch (a Balance column does not equal approved - paid months). Warnings: duplicate, stale_balance (balance left but the last entry is long ago).
 */
class LoanImportService
{
    public const MAX_ROWS = 5000;
    public const MAX_REPORTED_ISSUES = 500;
    private const MAX_COLUMN = 200;
    private const MAX_UNCOMPRESSED_BYTES = 52428800;
    private const MAX_ZIP_ENTRIES = 300;

    private const CODE_TITLES = ['code', 'salary no', 'employee no', 'employee number', 'employee id', 'emp no', 'emp id', 'staff no', 'staff number'];
    private const AMOUNT_TITLES = ['approved', 'approved amount', 'loan amount', 'amount'];
    private const DATE_TITLES = ['date', 'loan date', 'approval date', 'date approved'];
    private const BALANCE_TITLES = ['balance', 'loan balance', 'remaining', 'outstanding'];
    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'arp' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    private array $issues = [];
    private array $issueCounts = [];

    public function __construct(private LoanService $loans, private LoanPayrollService $payroll)
    {
    }

    public function run(string $path, int $companyId, ?User $actor, bool $commit): array
    {
        $this->issues = [];
        $this->issueCounts = [];
        $report = ['ok' => false, 'committed' => false, 'type' => 'loans', 'sheets' => [], 'summary' => [], 'issues' => [], 'issue_counts' => [], 'issues_truncated' => false];

        try {
            $grid = $this->readSheet($path, $sheetName);
        } catch (\Throwable $e) {
            $this->issue('', 0, 'error', 'unreadable_file', null, __('The file could not be read as an Excel workbook.'));

            return $this->finish($report);
        }
        if ($grid === null) {
            return $this->finish($report);
        }
        if ($grid === []) {
            $this->issue('', 0, 'error', 'missing_column', null, __('No "Loans Record" sheet was found.'));

            return $this->finish($report);
        }

        $plan = $this->buildPlan($grid, $sheetName, $companyId, $report);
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

    /** @return array<int, array>|null the grid of the Loans Record sheet; [] when the sheet does not exist; null when refused (issue recorded) */
    private function readSheet(string $path, ?string &$sheetName = null): ?array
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
        $wanted = null;
        foreach ($reader->listWorksheetNames($path) as $name) {
            if ($this->norm($name) === 'loans record') {
                $wanted = $name;
                break;
            }
        }
        if ($wanted === null) {
            return [];
        }
        $sheetName = $wanted;
        $reader->setLoadSheetsOnly([$wanted]);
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
        $sheet = $book->getSheetByName($wanted);
        $grid = $sheet->toArray(null, false, false, false);
        // Formula cells (name lookups) are not needed: only code, date, amounts and month cells are read, and those are values.
        $book->disconnectWorksheets();
        if (count($grid) > self::MAX_ROWS + 20) {
            $this->issue($wanted, 0, 'error', 'too_many_rows', null, __('The sheet has more than :max rows.', ['max' => self::MAX_ROWS]));

            return null;
        }

        return $grid;
    }

    private function norm(mixed $text): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(trim((string) $text))));
    }

    // ------------------------------------------------------------ analysis

    private function buildPlan(array $grid, string $sheet, int $cid, array &$report): array
    {
        $summary = ['rows' => 0, 'loans_new' => 0, 'duplicates_skipped' => 0, 'instalments' => 0, 'paid_instalments' => 0, 'paid_total' => 0.0, 'open_loans' => 0, 'open_balance' => 0.0, 'approved_total' => 0.0];
        $columns = $this->locate($grid, $sheet);
        if ($columns === null) {
            return ['items' => [], 'summary' => $summary];
        }
        [$dataStart, $col] = $columns;
        $report['sheets'][] = ['sheet' => $sheet, 'first_data_row' => $dataStart + 1, 'columns' => $col['titles'], 'month_columns' => count($col['months'])];

        $employees = [];
        foreach (Employee::where('created_by', $cid)->get(['id', 'employee_id']) as $e) {
            $employees[mb_strtolower(trim((string) $e->employee_id))] = (int) $e->id;
        }
        // (employee, start month, approved amount) of loans that exist already: a re-import must not duplicate them.
        $existing = [];
        foreach (HrLoan::forCompany($cid)->where('status', '!=', 'cancelled')->get(['employee_id', 'start_month', 'approved_amount']) as $loan) {
            $existing[$this->key((int) $loan->employee_id, $loan->start_month->format('Y-m-d'), (float) $loan->approved_amount)] = true;
        }

        $items = [];
        $currentMonth = Carbon::now()->startOfMonth()->toDateString();

        for ($r = $dataStart; $r < count($grid); $r++) {
            $row = $grid[$r];
            $excelRow = $r + 1;
            $code = $this->str($row[$col['code']] ?? null);
            if ($code === null || in_array($this->norm($code), ['total', 'totals', 'grand total'], true)) {
                continue;
            }
            $rawApproved = $row[$col['amount']] ?? null;
            $cells = [];
            foreach ($col['months'] as $c => $month) {
                $cell = $row[$c] ?? null;
                if ($this->str($cell) !== null) {
                    $cells[$month] = $cell;
                }
            }
            if ($this->str($rawApproved) === null && !$cells) {
                continue; // a code with no loan data
            }
            $summary['rows']++;

            $employeeId = $employees[mb_strtolower($code)] ?? null;
            if (!$employeeId) {
                $this->issue($sheet, $excelRow, 'error', 'unknown_employee', 'code', __('Unknown employee number: :code', ['code' => $code]));
                continue;
            }
            $bad = false;
            $approved = $this->number($rawApproved, $bad);
            if ($bad || $approved === null || $approved <= 0 || $approved > 999999999) {
                $this->issue($sheet, $excelRow, 'error', 'invalid_value', 'amount', __('The approved amount is missing or not valid.'));
                continue;
            }
            $loanDate = null;
            if (isset($col['date']) && $this->str($row[$col['date']] ?? null) !== null) {
                $badDate = false;
                $loanDate = $this->date($row[$col['date']], $badDate);
                if ($loanDate === null || $badDate) {
                    $this->issue($sheet, $excelRow, 'error', 'bad_date', 'date', __('The loan date is not valid.'));
                    continue;
                }
            }

            // month cells
            ksort($cells);
            $entries = [];
            $badCell = false;
            foreach ($cells as $month => $cell) {
                $isBad = false;
                $value = is_numeric($cell) || preg_match('/^[\d.,\s]+$/', trim((string) $cell)) ? $this->number($cell, $isBad) : null;
                if ($isBad) {
                    $badCell = true;
                    $this->issue($sheet, $excelRow, 'error', 'invalid_value', $month, __('The amount in :month is not valid.', ['month' => substr($month, 0, 7)]));
                    break;
                }
                if ($value !== null && $value > 0) {
                    $entries[$month] = ['type' => 'amount', 'amount' => $value];
                } elseif ($value === null) {
                    $entries[$month] = ['type' => 'skip', 'reason' => mb_substr(trim((string) $cell), 0, 255)];
                }
            }
            if ($badCell) {
                continue;
            }
            if (!$entries) {
                $this->issue($sheet, $excelRow, 'error', 'no_instalments', null, __('No instalment month has an entry for :code.', ['code' => $code]));
                continue;
            }

            $months = array_keys($entries);
            $start = $months[0];
            $last = end($months);
            $paid = 0.0;
            $planned = 0.0;
            $amounts = [];
            foreach ($entries as $month => $entry) {
                if ($entry['type'] !== 'amount') {
                    continue;
                }
                $amounts[] = $entry['amount'];
                if ($month <= $currentMonth) {
                    $paid += $entry['amount'];
                } else {
                    $planned += $entry['amount'];
                }
            }
            $paid = round($paid, 2);
            $planned = round($planned, 2);
            if (!$amounts) {
                $this->issue($sheet, $excelRow, 'error', 'no_instalments', null, __('No instalment month has an amount for :code.', ['code' => $code]));
                continue;
            }
            if ($paid + $planned > $approved + 0.005) {
                $this->issue($sheet, $excelRow, 'error', 'overpaid', 'amount', __('The instalments in the sheet (:sum) are more than the approved amount (:approved).', ['sum' => number_format($paid + $planned, 2, '.', ''), 'approved' => number_format($approved, 2, '.', '')]));
                continue;
            }
            $balance = round($approved - $paid, 2);
            if (isset($col['balance']) && $this->str($row[$col['balance']] ?? null) !== null) {
                $sheetBalance = $this->number($row[$col['balance']], $isBad);
                if ($isBad || $sheetBalance === null || abs($sheetBalance - $balance) > 0.005) {
                    $this->issue($sheet, $excelRow, 'error', 'balance_mismatch', 'balance', __('The balance in the sheet (:sheet) does not match the amount minus the paid months (:calc).', [
                        'sheet' => $sheetBalance === null ? '?' : number_format($sheetBalance, 2, '.', ''), 'calc' => number_format($balance, 2, '.', ''),
                    ]));
                    continue;
                }
            }

            $monthly = $this->mostCommon($amounts);
            $monthly = round(min($monthly, $approved), 2);
            $key = $this->key($employeeId, $start, $approved);
            if (isset($existing[$key])) {
                $summary['duplicates_skipped']++;
                $this->issue($sheet, $excelRow, 'warning', 'duplicate', null, __('Already imported or repeated in the file: :code, :month, :amount (skipped).', ['code' => $code, 'month' => substr($start, 0, 7), 'amount' => number_format($approved, 2, '.', '')]));
                continue;
            }
            $existing[$key] = true;

            // schedule: the entries of the sheet, then what is still unpaid
            $schedule = [];
            $seq = 1;
            foreach ($entries as $month => $entry) {
                if ($entry['type'] === 'amount') {
                    $isPaid = $month <= $currentMonth;
                    $schedule[] = ['sequence' => $seq++, 'due_month' => $month, 'amount' => $entry['amount'], 'status' => $isPaid ? 'paid' : 'scheduled',
                        'paid_at' => $isPaid ? min(Carbon::parse($month)->endOfMonth()->toDateTimeString(), now()->toDateTimeString()) : null];
                } else {
                    $schedule[] = ['sequence' => $seq++, 'due_month' => $month, 'amount' => $monthly, 'status' => 'skipped', 'skip_reason' => $entry['reason']];
                }
            }
            $remaining = round($approved - $paid - $planned, 2);
            if ($remaining > 0) {
                $from = Carbon::parse($last)->addMonthNoOverflow()->startOfMonth();
                if ($from->toDateString() < $currentMonth) {
                    $from = Carbon::parse($currentMonth);
                    $this->issue($sheet, $excelRow, 'warning', 'stale_balance', null, __(':code still owes :balance; the last entry is :month. The rest is scheduled from this month.', ['code' => $code, 'balance' => number_format($remaining, 2, '.', ''), 'month' => substr($last, 0, 7)]));
                }
                $cents = (int) round($remaining * 100);
                $step = max(1, (int) round($monthly * 100));
                $n = intdiv($cents + $step - 1, $step);
                if ($n > 600) {
                    $this->issue($sheet, $excelRow, 'error', 'invalid_value', 'amount', __('The instalment is too small for this amount.'));
                    continue;
                }
                for ($i = 0; $i < $n; $i++) {
                    $schedule[] = ['sequence' => $seq++, 'due_month' => $from->copy()->addMonthsNoOverflow($i)->toDateString(),
                        'amount' => round(($i === $n - 1 ? $cents - $step * ($n - 1) : $step) / 100, 2), 'status' => 'scheduled'];
                }
            }

            $items[] = [
                'row' => $excelRow, 'sheet' => $sheet, 'employee_id' => $employeeId, 'code' => $code, 'approved' => $approved, 'monthly' => $monthly, 'start' => $start,
                'approved_on' => $loanDate, 'schedule' => $schedule, 'paid' => $paid, 'balance' => $balance,
            ];
            $summary['loans_new']++;
            $summary['instalments'] += count($schedule);
            $summary['paid_instalments'] += count(array_filter($schedule, fn ($s) => $s['status'] === 'paid'));
            $summary['paid_total'] = round($summary['paid_total'] + $paid, 2);
            $summary['approved_total'] = round($summary['approved_total'] + $approved, 2);
            if ($balance > 0) {
                $summary['open_loans']++;
                $summary['open_balance'] = round($summary['open_balance'] + $balance, 2);
            }
        }

        return ['items' => $items, 'summary' => $summary];
    }

    /**
     * Header row and column positions.
     * @return array{0:int, 1:array}|null [first data row index, {code, amount, date?, balance?, months: [col => 'Y-m-01'], titles}]
     */
    private function locate(array $grid, string $sheet): ?array
    {
        $headerRow = null;
        $codeCol = null;
        for ($r = 0; $r < min(20, count($grid)) && $headerRow === null; $r++) {
            foreach ($grid[$r] as $c => $cell) {
                if ($cell !== null && in_array($this->norm($cell), self::CODE_TITLES, true) && $this->monthColumns($grid[$r])) {
                    $headerRow = $r;
                    $codeCol = $c;
                    break;
                }
            }
        }
        if ($headerRow === null) {
            $this->issue($sheet, 0, 'error', 'missing_column', 'code', __('No header row with an employee code column and month columns was found in the first 20 rows.'));

            return null;
        }
        $header = $grid[$headerRow];
        $find = function (array $aliases) use ($header, $codeCol) {
            foreach ($aliases as $alias) {
                foreach ($header as $c => $cell) {
                    if ($c !== $codeCol && $cell !== null && $this->norm($cell) === $alias) {
                        return $c;
                    }
                }
            }

            return null;
        };
        $amount = $find(self::AMOUNT_TITLES);
        if ($amount === null) {
            $this->issue($sheet, $headerRow + 1, 'error', 'missing_column', 'amount', __('The approved amount column was not found.'));

            return null;
        }
        $date = $find(self::DATE_TITLES);
        $balance = $find(self::BALANCE_TITLES);
        // Sub-header rows ("No.", "(QAR.)") sit between the header and the first loan: data starts after the last row whose code cell is empty.
        $dataStart = $headerRow + 1;
        while ($dataStart < count($grid) && $dataStart <= $headerRow + 3 && $this->str($grid[$dataStart][$codeCol] ?? null) === null) {
            $dataStart++;
        }
        $titles = ['code' => trim((string) $header[$codeCol]), 'amount' => trim((string) $header[$amount])];
        $date !== null && $titles['date'] = trim((string) $header[$date]);
        $balance !== null && $titles['balance'] = trim((string) $header[$balance]);
        $out = ['code' => $codeCol, 'amount' => $amount, 'months' => $this->monthColumns($header), 'titles' => $titles];
        $date !== null && $out['date'] = $date;
        $balance !== null && $out['balance'] = $balance;

        return [$dataStart, $out];
    }

    /** @return array<int, string> column index => first day of the month ('Y-m-01') */
    private function monthColumns(array $header): array
    {
        $out = [];
        foreach ($header as $c => $cell) {
            if ($cell === null || $cell === '') {
                continue;
            }
            if (is_numeric($cell) && (float) $cell > 30000 && (float) $cell < 80000) {
                $out[$c] = Carbon::instance(XlDate::excelToDateTimeObject((float) $cell))->startOfMonth()->toDateString();
                continue;
            }
            if (is_string($cell) && preg_match('/^\s*([a-z]{3,9})[\s.\-\/]*(\d{2}|\d{4})\s*$/i', $cell, $m) && isset(self::MONTHS[strtolower(substr($m[1], 0, 3))])) {
                $year = (int) $m[2] < 100 ? 2000 + (int) $m[2] : (int) $m[2];
                $out[$c] = sprintf('%04d-%02d-01', $year, self::MONTHS[strtolower(substr($m[1], 0, 3))]);
            }
        }

        return $out;
    }

    private function key(int $employeeId, string $start, float $approved): string
    {
        return $employeeId . '|' . substr($start, 0, 7) . '|' . number_format($approved, 2, '.', '');
    }

    /** The most frequent value (ties: the larger one). */
    private function mostCommon(array $amounts): float
    {
        $counts = [];
        foreach ($amounts as $a) {
            $k = number_format($a, 2, '.', '');
            $counts[$k] = ($counts[$k] ?? 0) + 1;
        }
        uksort($counts, fn ($a, $b) => $counts[$b] <=> $counts[$a] ?: (float) $b <=> (float) $a);

        return (float) array_key_first($counts);
    }

    // ------------------------------------------------------------ saving

    private function apply(array $items, int $cid, ?User $actor): void
    {
        $actorId = $actor?->id ?? $cid;
        foreach ($items as $item) {
            $loan = $this->loans->persist($cid, $actorId, [
                'employee_id' => $item['employee_id'], 'requested_amount' => $item['approved'], 'approved_on' => $item['approved_on'],
                'is_imported' => true, 'notes' => 'Imported from the loans record sheet, row ' . $item['row'],
            ], $item['approved'], $item['monthly'], Carbon::parse($item['start']), $item['schedule']);
            LoanLedger::event($loan, 'import', $actorId, null, (float) $item['approved'], 'Imported from the loans record, row ' . $item['row']
                . ' (paid ' . number_format($item['paid'], 2, '.', '') . ', balance ' . number_format($item['balance'], 2, '.', '') . ')');
            LoanLedger::audit($loan, ['imported' => [null, number_format($item['approved'], 2, '.', '') . ' / ' . number_format($item['monthly'], 2, '.', '')]]);
            // Open loans start the normal payroll hand-off for what is still unpaid (nothing is created for months already paid).
            $this->payroll->sync($loan, $actorId);
        }
    }

    // ------------------------------------------------------------ coercion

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

    private function date(mixed $v, ?bool &$bad = false): ?string
    {
        $bad = false;
        if ($v === null || (is_string($v) && trim($v) === '')) {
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
        if ($v === null || (is_string($v) && trim($v) === '')) {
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
