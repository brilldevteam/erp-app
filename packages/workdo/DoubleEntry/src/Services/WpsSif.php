<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * G3d (PROVISIONAL, Shakir #52; plan section 8.6): the Qatar WPS Salary Information File (SIF) of one payroll.
 *
 * Fixed layout of the published WPS file format (Commercial Bank of Qatar "Wage Protection System - File Format
 * Specifications"): CSV (RFC 4180), row 1 the 11 header titles, row 2 their values, row 3 the 22 record titles, then
 * one row per employee. File name SIF_<employer EID>_<payer bank>_<YYYYMMDD>_<HHMM>.csv. The order is fixed and
 * cannot be changed by users. Before live use the company checks the accepted SIF version and a sample with its bank.
 *
 * Nothing is guessed: a missing or malformed value refuses the whole file and lists every problem. Text that a
 * spreadsheet could read as a formula is refused, not altered. Bank numbers leave the server only inside this file;
 * the audit keeps the user, payroll, record count, total and SHA-256 of the file, never its content.
 */
class WpsSif
{
    public const SWITCH = 'wps_file_export';
    public const EMPLOYER_EID = 'wps_employer_eid';
    public const PAYER_EID = 'wps_payer_eid';
    public const PAYER_BANK = 'wps_payer_bank_code';
    public const PAYER_IBAN = 'wps_payer_iban';
    public const VERSION = 'wps_sif_version';
    public const REASONS = 'wps_deduction_reasons';   // JSON {deduction_type_id: reason code}
    public const LOAN_REASON = 'wps_loan_reason';
    public const LEAVE_REASON = 'wps_leave_reason';

    /** Annex 2 of the file format: bank short names in Qatar. */
    public const BANKS = ['ABQ' => 'Al Ahli Bank', 'ARB' => 'Arab Bank', 'BBQ' => 'Barwa Bank', 'BNP' => 'BNP Paribas', 'CBQ' => 'Commercial Bank of Qatar',
        'DBQ' => 'Doha Bank', 'HSB' => 'HSBC Bank Middle East', 'IBQ' => 'International Bank of Qatar', 'IIB' => 'Qatar International Islamic Bank',
        'KCB' => 'Al Khaliji Bank', 'MAR' => 'Masref Al Rayyan Bank', 'MSQ' => 'Mashreq Bank', 'QDB' => 'Qatar Development Bank', 'QIB' => 'Qatar Islamic Bank',
        'QNB' => 'Qatar National Bank', 'SCB' => 'Standard Chartered Bank', 'UBL' => 'United Bank Ltd'];

    /** SIF deduction reasons (initial WPS list). */
    public const REASON_CODES = ['01' => 'Deductions related to working hours', '02' => 'Deductions related to the work arrangements',
        '03' => 'Deductions related to harm or damage', '04' => 'Deductions related to advances payment', '99' => 'Other Reasons'];

    public const HEADER = ['Employer EID', 'File Creation Date', 'File Creation Time', 'Payer EID', 'Payer QID', 'Payer Bank Short Name', 'Payer IBAN',
        'Salary Year and Month', 'Total Salaries', 'Total Records', 'SIF Version'];

    public const RECORD = ['Record Sequence', 'Employee QID', 'Employee Visa ID', 'Employee Name', 'Employee Bank Short Name', 'Employee Account',
        'Salary Frequency', 'Number of Working days', 'Net Salary', 'Basic Salary', 'Extra hours', 'Extra income', 'Deductions', 'Payment Type',
        'Notes / Comments', 'Housing Allowance', 'Food Allowance', 'Transportation Allowance', 'Over Time Allowance', 'Deduction Reason Code',
        'Extra Field 1', 'Extra Field 2'];

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::SWITCH, $company ?? creatorId());
    }

    /** @return array{employer_eid:string, payer_eid:string, payer_bank:string, payer_iban:string, version:string, reasons:array<int,string>, loan_reason:string, leave_reason:string} */
    public static function settings(?int $company = null): array
    {
        $company ??= creatorId();
        $get = fn ($k) => trim((string) company_setting($k, $company));
        $reasons = [];
        foreach (json_decode($get(self::REASONS), true) ?: [] as $type => $code) {
            if ((int) $type > 0 && isset(self::REASON_CODES[(string) $code])) {
                $reasons[(int) $type] = (string) $code;
            }
        }

        return ['employer_eid' => $get(self::EMPLOYER_EID), 'payer_eid' => $get(self::PAYER_EID), 'payer_bank' => strtoupper($get(self::PAYER_BANK)),
            'payer_iban' => strtoupper(str_replace(' ', '', $get(self::PAYER_IBAN))), 'version' => $get(self::VERSION), 'reasons' => $reasons,
            'loan_reason' => $get(self::LOAN_REASON), 'leave_reason' => $get(self::LEAVE_REASON)];
    }

    /** Problems with the company settings (no file can be made while any exists). */
    public function settingsProblems(?int $company = null): array
    {
        $s = self::settings($company);
        $out = [];
        foreach (['employer_eid' => __('Employer establishment ID'), 'payer_eid' => __('Payer establishment ID')] as $key => $label) {
            if (!preg_match('/^\d{7,8}$/', $s[$key])) {
                $out[] = __(':field must be 7 or 8 digits.', ['field' => $label]);
            }
        }
        if (!isset(self::BANKS[$s['payer_bank']])) {
            $out[] = __('Choose the payer bank.');
        }
        if (!preg_match('/^QA\d{2}[A-Z0-9]{25}$/', $s['payer_iban'])) {
            $out[] = __('Payer IBAN must be a 29-character Qatar IBAN (QA...).');
        }
        if (strlen($s['version']) > 35 || $this->unsafe($s['version'])) {
            $out[] = __('SIF version is not valid.');
        }

        return $out;
    }

    /**
     * Build the file of one payroll. Returns [file name, content, records, total]; throws DomainException with every
     * problem joined when the file cannot be made.
     */
    public function build(int $payrollId): array
    {
        $company = (int) creatorId();
        $payroll = DB::table('payrolls')->where('created_by', $company)->where('id', $payrollId)->first();
        if (!$payroll) {
            abort(404);
        }
        $problems = $this->settingsProblems($company);
        $s = self::settings($company);
        $frequency = match (strtolower((string) $payroll->payroll_frequency)) {
            'monthly' => 'M',
            'biweekly', 'bi-weekly', 'bi_weekly' => 'B',
            default => null,
        };
        if (!$frequency) {
            $problems[] = __('The payroll frequency must be monthly or bi-weekly for WPS.');
        }
        $entries = DB::table('payroll_entries as pe')
            ->leftJoin('employees as e', fn ($j) => $j->on('e.user_id', '=', 'pe.employee_id')->where('e.created_by', $company))
            ->leftJoin('users as u', 'u.id', '=', 'pe.employee_id')
            ->where('pe.created_by', $company)->where('pe.payroll_id', $payrollId)->orderBy('pe.id')
            ->get(['pe.*', 'e.qid_number', 'e.visa_id', 'e.wps_bank_code', 'e.account_number', 'u.name as person']);
        if ($entries->isEmpty()) {
            $problems[] = __('The payroll has no payslips.');
        }
        $types = DB::table('deduction_types')->where('created_by', $company)->get(['id', 'name'])->groupBy(fn ($t) => mb_strtolower(trim((string) $t->name)));

        $rows = [];
        $total = 0.0;
        $seen = [];
        foreach ($entries->values() as $i => $e) {
            $name = trim(preg_replace('/\s+/', ' ', (string) $e->person));
            $who = $name !== '' ? $name : '#'.$e->employee_id;
            $err = function (string $m) use (&$problems, $who) { $problems[] = $who.': '.$m; };
            $qid = preg_replace('/\s+/', '', (string) $e->qid_number);
            $visa = trim((string) $e->visa_id);
            if ($qid !== '' && !preg_match('/^\d{11}$/', $qid)) {
                $err(__('QID must be 11 digits.'));
            }
            if ($qid === '' && ($visa === '' || strlen($visa) > 12 || !preg_match('/^[A-Za-z0-9]+$/', $visa))) {
                $err(__('Needs a QID, or a visa ID of up to 12 letters and digits.'));
            }
            $idKey = $qid !== '' ? 'q'.$qid : 'v'.$visa;
            if (isset($seen[$idKey])) {
                $err(__('The same QID or visa ID appears twice.'));
            }
            $seen[$idKey] = true;
            if (count(explode(' ', $name)) < 2 || mb_strlen($name) > 70 || $this->unsafe($name)) {
                $err(__('Name must have at least two parts, up to 70 characters, and no formula characters.'));
            }
            $bank = strtoupper(trim((string) $e->wps_bank_code));
            if (!isset(self::BANKS[$bank])) {
                $err(__('WPS bank short name is missing or unknown.'));
            }
            $account = strtoupper(str_replace(' ', '', (string) $e->account_number));
            if ($account === '' || strlen($account) > 29 || !preg_match('/^[A-Z0-9]+$/', $account)) {
                $err(__('Bank account is missing or not valid.'));
            } elseif ($bank !== $s['payer_bank'] && !preg_match('/^QA\d{2}[A-Z0-9]{25}$/', $account)) {
                $err(__('The account is in another bank than the payer: an IBAN is needed.'));
            }

            $m = fn ($v) => round((float) $v, 2);
            $leave = $m($e->half_day_deduction) + $m($e->absent_day_deduction) + $m($e->unpaid_leave_deduction) + $m($e->unpaid_holiday_deduction ?? 0);
            $extra = $m($e->total_allowances) + $m($e->total_manual_overtimes ?? 0) + $m($e->attendance_overtime_amount ?? 0);
            $deductions = round($m($e->total_deductions) + $m($e->total_loans) + $leave, 2);
            $basic = $m($e->basic_salary);
            $net = $m($e->net_pay);
            if ($basic <= 0) {
                $err(__('Basic salary must be above zero.'));
            }
            if (abs(round($basic + $extra - $deductions, 2) - $net) >= 0.01) {
                $err(__('Net pay does not equal basic + extra income - deductions.'));
            }
            if ($net <= 0) {
                $err(__('Net pay is not above zero.'));
            }
            $hours = round((float) ($e->manual_overtime_hours ?? 0) + (float) ($e->attendance_overtime_hours ?? 0), 2);
            if ($hours > 999.99) {
                $err(__('Extra hours are above 999.99.'));
            }
            $days = (int) round(max(0, (float) $e->working_days - (float) $e->absent_days - (float) $e->unpaid_leave_days - (float) ($e->unpaid_holiday_days ?? 0) - (float) $e->half_days * 0.5));

            // One reason code per record: the single code of all deduction parts, or 99 with the parts in the notes.
            $codes = [];
            $parts = [];
            foreach (json_decode((string) $e->deductions_breakdown, true) ?: [] as $label => $amount) {
                if (round((float) $amount, 2) == 0.0) {
                    continue;
                }
                $match = $types->get(mb_strtolower(trim((string) $label)), collect());
                $code = $match->count() === 1 ? ($s['reasons'][(int) $match->first()->id] ?? null) : null;
                if (!$code) {
                    $err(__('Deduction ":name" has no WPS reason code.', ['name' => $label]));
                }
                $codes[] = $code;
                $parts[] = $label.' '.number_format((float) $amount, 2, '.', '');
            }
            if ($m($e->total_loans) != 0.0) {
                isset(self::REASON_CODES[$s['loan_reason']]) ? $codes[] = $s['loan_reason'] : $err(__('Loan repayments need a WPS reason code (settings).'));
                $parts[] = __('Loan').' '.number_format($m($e->total_loans), 2, '.', '');
            }
            if ($leave != 0.0) {
                isset(self::REASON_CODES[$s['leave_reason']]) ? $codes[] = $s['leave_reason'] : $err(__('Absence and unpaid leave need a WPS reason code (settings).'));
                $parts[] = __('Absence/unpaid leave').' '.number_format($leave, 2, '.', '');
            }
            $codes = array_values(array_unique(array_filter($codes)));
            $reason = $deductions == 0.0 ? '' : (count($codes) === 1 ? $codes[0] : '99');
            $notes = $reason === '99' ? implode('; ', $parts) : '';
            if (mb_strlen($notes) > 300 || $this->unsafe($notes)) {
                $err(__('Deduction notes are too long or start with a formula character.'));
            }

            $rows[] = [str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT), $qid, $qid === '' ? $visa : '', $name, $bank, $account, (string) $frequency,
                (string) $days, $this->dec($net), $this->dec($basic), $this->dec($hours), $this->dec($extra), $this->dec($deductions), '', $notes,
                '0', '0', '0', '0', $reason, '', ''];
            $total = round($total + $net, 2);
        }
        if ($problems) {
            throw new DomainException(implode("\n", array_values(array_unique($problems))));
        }

        $now = now();
        $month = substr((string) ($payroll->pay_period_end ?? $payroll->pay_date), 0, 7);
        $header = [$s['employer_eid'], $now->format('Ymd'), $now->format('Hi'), $s['payer_eid'], '', $s['payer_bank'], $s['payer_iban'],
            str_replace('-', '', $month), $this->dec($total), (string) count($rows), $s['version']];
        $lines = [self::HEADER, $header, self::RECORD, ...$rows];
        $content = implode("\r\n", array_map(fn ($r) => implode(',', array_map([$this, 'csv'], $r)), $lines))."\r\n";
        $file = 'SIF_'.$s['employer_eid'].'_'.$s['payer_bank'].'_'.$now->format('Ymd').'_'.$now->format('Hi').'.csv';

        return [$file, $content, count($rows), $total];
    }

    /** Build, audit and return [file name, content]. */
    public function export(int $payrollId): array
    {
        abort_unless(self::enabled(), 403, ProvisionalFeatures::keyAllowed(self::SWITCH) ? __('The WPS file export is switched off for this company.') : ProvisionalFeatures::lockedMessage());
        [$file, $content, $records, $total] = $this->build($payrollId);
        $company = (int) creatorId();
        DB::transaction(function () use ($company, $payrollId, $file, $content, $records, $total) {
            $id = DB::table('wps_exports')->insertGetId([
                'created_by' => $company, 'payroll_id' => $payrollId, 'file_name' => $file, 'sif_version' => self::settings($company)['version'] ?: null,
                'records' => $records, 'total' => $total, 'sha256' => hash('sha256', $content), 'exported_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(AuditTrail::class)->summary('wps_export', $company, $id, $file, 'exported', ['payroll' => $payrollId, 'records' => $records, 'total' => $total]);
        });

        return [$file, $content];
    }

    private function dec(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    /** RFC 4180: quote a value holding a comma, quote, or any character other than letters, digits and spaces. */
    private function csv(string $v): string
    {
        return preg_match('/^[A-Za-z0-9 .\/]*$/', $v) ? $v : '"'.str_replace('"', '""', $v).'"';
    }

    /** Text a spreadsheet could run as a formula, or with line breaks or tabs. */
    private function unsafe(string $v): bool
    {
        return $v !== '' && (preg_match('/^[=+\-@]/', $v) || preg_match('/[\t\r\n]/', $v));
    }
}
