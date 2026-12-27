<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\GratuityPreview;
use Workdo\DoubleEntry\Services\PayrollAccruals;
use Workdo\DoubleEntry\Services\PayrollPosting;
use Workdo\DoubleEntry\Services\PensionPreview;
use Workdo\DoubleEntry\Services\WpsSif;

/**
 * G3 payroll posting (PROVISIONAL, Shakir #52; docs/plans/finance-g3-payroll-plan.md section 8): full payroll journal,
 * gratuity and pension accrual runs, WPS SIF file, server locks, permissions and company isolation.
 * Brill (664) has no real employees or payrolls; the fixtures below are the whole list.
 */
class PayrollPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const BANK = 25;   // Brill bank account with a GL account

    private int $expense;
    private int $payable;
    private int $loans;
    private int $deductionAccount;
    private int $gratuityExpense;
    private int $gratuityProvision;
    private int $pensionExpense;
    private int $pensionPayable;
    private int $deductionType;
    private int $department;
    private int $centre = 298;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        $this->expense = $this->account('5200', '52');
        $this->payable = $this->account('2100', '21');
        $this->loans = $this->account('1300', '13');
        $this->deductionAccount = $this->account('2100', '21');
        $this->gratuityExpense = $this->account('5200', '52');
        $this->gratuityProvision = $this->account('2100', '21');
        $this->pensionExpense = $this->account('5200', '52');
        $this->pensionPayable = $this->account('2100', '21');
        $this->deductionType = DB::table('deduction_types')->insertGetId(['name' => 'Fine '.uniqid(), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->department = DB::table('departments')->insertGetId(['department_name' => 'G3 Kitchen', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function set(array $values, int $company = self::COMPANY): void
    {
        foreach ($values as $k => $v) {
            setSetting($k, $v, $company);
        }
        Cache::forget('company_settings_'.$company);
        Cache::forget('company_settings_'.$company.'_public');
    }

    private function account(string $like, string $prefix): int
    {
        return DB::table('chart_of_accounts')->insertGetId([
            'account_code' => $prefix.random_int(10000, 99999), 'account_name' => 'G3 '.$prefix.' '.uniqid(),
            'account_type_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $like)->value('account_type_id'),
            'normal_balance' => $prefix === '52' || $prefix === '13' ? 'debit' : 'credit', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'level' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'G3 Staff '.uniqid(), 'email' => 'g3-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        if ($permissions) {
            $user->givePermissionTo($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function employee(string $name, array $values = []): array
    {
        $user = DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'g3e-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 0, 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('employees')->insertGetId($values + [
            'employee_id' => 'G3-'.uniqid(), 'user_id' => $user, 'date_of_joining' => '2024-01-01', 'employment_type' => 'Full Time', 'basic_salary' => 3000,
            'department_id' => $this->department, 'nationality_code' => 'QA', 'qid_number' => '28412345678', 'account_number' => 'QA12QNBA000000000000123456789',
            'wps_bank_code' => 'QNB', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'user' => $user];
    }

    private function payroll(string $payDate, array $values = []): int
    {
        return DB::table('payrolls')->insertGetId($values + [
            'title' => 'G3 '.$payDate, 'payroll_frequency' => 'monthly', 'pay_period_start' => substr($payDate, 0, 8).'01', 'pay_period_end' => $payDate, 'pay_date' => $payDate,
            'status' => 'completed', 'is_payroll_paid' => 'unpaid', 'total_net_pay' => 0, 'bank_account_id' => self::BANK,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Basic 3000 + allowances 500 - absence 100 = gross 3400; deductions 200 (fine), loans 300; net 2900. */
    private function payslip(int $payroll, int $employee, array $values = []): int
    {
        $fine = DB::table('deduction_types')->where('id', $this->deductionType)->value('name');

        return DB::table('payroll_entries')->insertGetId($values + [
            'payroll_id' => $payroll, 'employee_id' => $employee, 'basic_salary' => 3000, 'total_allowances' => 500, 'total_manual_overtimes' => 0,
            'absent_day_deduction' => 100, 'half_day_deduction' => 0, 'unpaid_leave_deduction' => 0, 'unpaid_holiday_deduction' => 0, 'attendance_overtime_amount' => 0,
            'total_deductions' => 200, 'total_loans' => 300, 'gross_pay' => 3400, 'net_pay' => 2900, 'working_days' => 30, 'absent_days' => 1,
            'allowances_breakdown' => json_encode(['Housing' => 500]), 'deductions_breakdown' => json_encode([$fine => 200]), 'loans_breakdown' => json_encode(['Car' => 300]),
            'status' => 'unpaid', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function postingOn(string $start = '2026-11'): void
    {
        $this->set([
            PayrollPosting::SWITCH => 'on', PayrollPosting::START => $start, PayrollPosting::EXPENSE => (string) $this->expense,
            PayrollPosting::PAYABLE => (string) $this->payable, PayrollPosting::LOANS => (string) $this->loans,
            PayrollPosting::DEDUCTIONS => json_encode([$this->deductionType => $this->deductionAccount]),
            PayrollPosting::CENTRES => json_encode([$this->department => $this->centre]),
        ]);
    }

    private function pay(int $entry)
    {
        return $this->from('/dashboard')->patch(route('hrm.payroll-entries.pay', $entry));
    }

    private function lines(int $journal): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journal)->orderBy('id')
            ->get(['account_id', 'debit_amount', 'credit_amount', 'cost_centre_id'])
            ->map(fn ($l) => [(int) $l->account_id, (float) $l->debit_amount, (float) $l->credit_amount, $l->cost_centre_id ? (int) $l->cost_centre_id : null])->all();
    }

    public function test_switch_off_keeps_the_old_single_journal(): void
    {
        $e = $this->employee('Old Path Worker');
        $entry = $this->payslip($this->payroll('2026-11-30'), $e['user']);
        $this->pay($entry)->assertSessionHas('success');

        $journal = DB::table('journal_entries')->where('created_by', self::COMPANY)->where('reference_type', 'payroll')->where('reference_id', $entry)->first();
        $this->assertNotNull($journal);
        $this->assertSame(2900.0, (float) $journal->total_debit);
        $codes = DB::table('journal_entry_items as i')->join('chart_of_accounts as c', 'c.id', '=', 'i.account_id')->where('i.journal_entry_id', $journal->id)->orderBy('i.id')->pluck('c.account_code')->all();
        $this->assertSame('5200', $codes[0]);
        $this->assertFalse(DB::table('journal_entries')->where('reference_type', PayrollPosting::ACCRUAL)->where('reference_id', $entry)->exists());
        $this->assertNull(DB::table('payroll_entries')->where('id', $entry)->value('accrual_journal_id'));
    }

    public function test_full_journal_posts_accrual_and_payment_atomically(): void
    {
        $this->postingOn();
        $e = $this->employee('Full Path Worker');
        $entry = $this->payslip($this->payroll('2026-11-30'), $e['user']);
        $bankBefore = DB::table('bank_transactions')->where('reference_number', 'PAYROLL-'.$entry)->count();
        $this->pay($entry)->assertSessionHas('success');

        $row = DB::table('payroll_entries')->where('id', $entry)->first();
        $this->assertSame('paid', $row->status);
        $accrual = DB::table('journal_entries')->find($row->accrual_journal_id);
        $this->assertSame('2026-11-30', substr((string) $accrual->journal_date, 0, 10));
        $this->assertSame(PayrollPosting::ACCRUAL, $accrual->reference_type);
        $this->assertSame([
            [$this->expense, 3400.0, 0.0, $this->centre],
            [$this->deductionAccount, 0.0, 200.0, null],
            [$this->loans, 0.0, 300.0, null],
            [$this->payable, 0.0, 2900.0, null],
        ], $this->lines($accrual->id));
        $payment = DB::table('journal_entries')->find($row->payment_journal_id);
        $this->assertSame('payroll', $payment->reference_type);
        $bankGl = (int) DB::table('bank_accounts')->where('id', self::BANK)->value('gl_account_id');
        $this->assertSame([[$this->payable, 2900.0, 0.0, null], [$bankGl, 0.0, 2900.0, null]], $this->lines($payment->id));
        $this->assertSame($bankBefore + 1, DB::table('bank_transactions')->where('reference_number', 'PAYROLL-'.$entry)->count());
        $this->assertSame($this->department, (int) $row->posted_department_id);
        $this->assertSame($this->centre, (int) $row->posted_cost_centre_id);
        // Payable nets to zero.
        $net = DB::table('journal_entry_items')->where('account_id', $this->payable)->selectRaw('SUM(debit_amount) - SUM(credit_amount) as n')->value('n');
        $this->assertEqualsWithDelta(0.0, (float) $net, 0.001);

        // A second click finds it paid and writes nothing.
        $count = DB::table('journal_entries')->where('created_by', self::COMPANY)->count();
        $this->pay($entry)->assertSessionHas('error');
        $this->assertSame($count, DB::table('journal_entries')->where('created_by', self::COMPANY)->count());
    }

    public function test_bad_or_unmapped_payslip_is_refused_and_nothing_is_written(): void
    {
        $this->postingOn();
        $e = $this->employee('Refused Worker');
        $payroll = $this->payroll('2026-11-30');
        $mismatch = $this->payslip($payroll, $e['user'], ['deductions_breakdown' => json_encode(['Unknown thing' => 150])]);
        $nullJson = $this->payslip($payroll, $this->employee('Null Json')['user'], ['allowances_breakdown' => null]);
        $before = [DB::table('journal_entries')->where('created_by', self::COMPANY)->count(), DB::table('bank_transactions')->where('created_by', self::COMPANY)->count()];

        foreach ([$mismatch, $nullJson] as $entry) {
            $this->pay($entry)->assertSessionHas('error');
            $this->assertSame('unpaid', DB::table('payroll_entries')->where('id', $entry)->value('status'));
        }
        $this->assertSame($before, [DB::table('journal_entries')->where('created_by', self::COMPANY)->count(), DB::table('bank_transactions')->where('created_by', self::COMPANY)->count()]);

        // Deduction type not mapped to an account.
        $this->set([PayrollPosting::DEDUCTIONS => '{}']);
        $entry = $this->payslip($payroll, $this->employee('Unmapped')['user']);
        $this->pay($entry)->assertSessionHas('error');
        $this->assertSame('unpaid', DB::table('payroll_entries')->where('id', $entry)->value('status'));
    }

    public function test_before_the_start_month_and_closed_month(): void
    {
        $this->postingOn('2026-12');
        $entry = $this->payslip($this->payroll('2026-11-30'), $this->employee('Early Worker')['user']);
        $this->pay($entry)->assertSessionHas('success');
        $this->assertNull(DB::table('payroll_entries')->where('id', $entry)->value('accrual_journal_id'));

        // Accrual month closed: refused, nothing written.
        $this->postingOn('2026-10');
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2021-01-01', 'closed_through' => '2026-10-31', 'updated_at' => now()]);
        $entry = $this->payslip($this->payroll('2026-10-31'), $this->employee('Closed Worker')['user']);
        $this->pay($entry)->assertSessionHas('error');
        $this->assertSame('unpaid', DB::table('payroll_entries')->where('id', $entry)->value('status'));
    }

    public function test_server_lock_and_allow_list_per_key(): void
    {
        config(['provisional.finance' => false, 'provisional.allow' => []]);
        $this->postingOn();
        $this->assertFalse(PayrollPosting::enabled());
        $entry = $this->payslip($this->payroll('2026-11-30'), $this->employee('Locked Worker')['user']);
        $this->pay($entry)->assertSessionHas('success');
        $this->assertNull(DB::table('payroll_entries')->where('id', $entry)->value('accrual_journal_id'));
        $this->from('/dashboard')->put(route('double-entry.payroll-posting.switch'), ['key' => WpsSif::SWITCH, 'enabled' => true])->assertSessionHas('error');
        $this->assertNotSame('on', company_setting(WpsSif::SWITCH, self::COMPANY));

        config(['provisional.allow' => [WpsSif::SWITCH]]);
        $this->set([WpsSif::SWITCH => 'on', PayrollAccruals::GRATUITY => 'on']);
        $this->assertTrue(WpsSif::enabled());
        $this->assertFalse(PayrollAccruals::enabled('gratuity'));
        $this->assertFalse(PayrollPosting::enabled());
        $this->from('/dashboard')->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-11'])->assertForbidden();
    }

    private function gratuitySetup(): void
    {
        $this->set([
            GratuityPreview::ENABLED => 'on', GratuityPreview::DAYS_PER_YEAR => '21', GratuityPreview::DIVISOR => '30', GratuityPreview::MINIMUM_YEARS => '1',
            GratuityPreview::PARTIAL_YEARS => 'prorate', GratuityPreview::TYPES => json_encode(['Full Time']),
            PayrollAccruals::GRATUITY => 'on', PayrollAccruals::KEYS['gratuity_expense'] => (string) $this->gratuityExpense,
            PayrollAccruals::KEYS['gratuity_provision'] => (string) $this->gratuityProvision, PayrollPosting::CENTRES => json_encode([$this->department => $this->centre]),
        ]);
    }

    public function test_gratuity_runs_post_the_change_per_employee_and_reverse_latest_first(): void
    {
        $this->gratuitySetup();
        $a = $this->employee('Gratuity One', ['date_of_joining' => '2024-10-31']);
        $b = $this->employee('Gratuity Two', ['date_of_joining' => '2024-10-31']);
        $unknown = $this->employee('Gratuity Unknown', ['basic_salary' => null]);

        // No opening provision: blocked; posting needs confirmation.
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-10'])->assertSessionHas('error');
        $this->put(route('double-entry.payroll-posting.opening'), ['employee_id' => $a['user'], 'amount' => 0, 'as_of' => '2026-09-30'])->assertSessionHas('success');
        $this->put(route('double-entry.payroll-posting.opening'), ['employee_id' => $b['user'], 'amount' => 1000, 'as_of' => '2026-09-30'])->assertSessionHas('success');
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-10', 'confirm_blocked' => true])->assertSessionHas('success');

        // 3000/30 x 21 x 2 years = 4200 for each. A: 4200 - 0; B: 4200 - 1000.
        $run = DB::table('payroll_accrual_runs')->where('created_by', self::COMPANY)->where('kind', 'gratuity')->where('month', '2026-10')->first();
        $this->assertSame(7400.0, (float) $run->amount);
        $this->assertCount(1, json_decode($run->blocked, true));
        $this->assertSame([[$this->gratuityExpense, 7400.0, 0.0, $this->centre], [$this->gratuityProvision, 0.0, 7400.0, null]], $this->lines($run->journal_entry_id));
        $this->assertSame('2026-10-31', substr((string) DB::table('journal_entries')->where('id', $run->journal_entry_id)->value('journal_date'), 0, 10));

        // Same month again refused; opening locked once posted.
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-10', 'confirm_blocked' => true])->assertSessionHas('error');
        $this->put(route('double-entry.payroll-posting.opening'), ['employee_id' => $a['user'], 'amount' => 5, 'as_of' => '2026-09-30'])->assertSessionHas('error');

        // Salary cut for A: November line is negative for A.
        DB::table('employees')->where('id', $a['id'])->update(['basic_salary' => 1500]);
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-11', 'confirm_blocked' => true])->assertSessionHas('success');
        $nov = DB::table('payroll_accrual_runs')->where('created_by', self::COMPANY)->where('kind', 'gratuity')->where('month', '2026-11')->first();
        $lineA = DB::table('payroll_accrual_lines')->where('run_id', $nov->id)->where('employee_id', $a['user'])->first();
        $this->assertLessThan(0, (float) $lineA->amount);
        $this->assertEqualsWithDelta(4200.0, (float) $lineA->previous, 0.001);

        // Reverse October first: refused (November is later). Reverse November, then October.
        $this->post(route('double-entry.payroll-posting.reverse', 'gratuity'), ['month' => '2026-10', 'reason' => 'test'])->assertSessionHas('error');
        $this->post(route('double-entry.payroll-posting.reverse', 'gratuity'), ['month' => '2026-11', 'reason' => 'salary fix'])->assertSessionHas('success');
        $this->assertNotNull(DB::table('payroll_accrual_runs')->where('id', $nov->id)->value('reversed_at'));
        $rev = DB::table('journal_entries')->where('reversal_of_id', $nov->journal_entry_id)->first();
        $this->assertNotNull($rev);
        // November can be posted again after the reversal.
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-11', 'confirm_blocked' => true])->assertSessionHas('success');
        $this->assertSame(2, DB::table('payroll_accrual_runs')->where('created_by', self::COMPANY)->where('kind', 'gratuity')->where('month', '2026-11')->count());
        $this->assertNotNull($unknown);
    }

    public function test_pension_employer_run_uses_paid_payslips_with_cap_once(): void
    {
        $this->set([
            PensionPreview::ENABLED => 'on', PensionPreview::NATIONALITIES => json_encode(['QA']), PensionPreview::EMPLOYEE_RATE => '7', PensionPreview::EMPLOYER_RATE => '14',
            PayrollAccruals::PENSION => 'on', PayrollAccruals::KEYS['pension_expense'] => (string) $this->pensionExpense,
            PayrollAccruals::KEYS['pension_payable'] => (string) $this->pensionPayable, PayrollAccruals::PENSION_BASE => 'gross',
        ]);
        $this->assertNotEmpty(app(PayrollAccruals::class)->blockers('pension'));   // cap not set
        $this->set([PayrollAccruals::PENSION_CAP => '3000']);
        $this->assertSame([], app(PayrollAccruals::class)->blockers('pension'));

        $payroll = $this->payroll('2026-11-30');
        $qa = $this->employee('Pension Qatari');
        $other = $this->employee('Pension Other', ['nationality_code' => 'IN']);
        $missing = $this->employee('Pension Missing', ['nationality_code' => null]);
        foreach ([$qa, $other, $missing] as $e) {
            $this->payslip($payroll, $e['user'], ['status' => 'paid']);
        }
        $this->payslip($payroll, $this->employee('Pension Unpaid')['user']);   // unpaid: ignored

        $this->post(route('double-entry.payroll-posting.post', 'pension'), ['month' => '2026-11'])->assertSessionHas('error');   // one blocked
        $this->post(route('double-entry.payroll-posting.post', 'pension'), ['month' => '2026-11', 'confirm_blocked' => true])->assertSessionHas('success');
        $run = DB::table('payroll_accrual_runs')->where('created_by', self::COMPANY)->where('kind', 'pension')->where('month', '2026-11')->first();
        // Gross 3400 capped at 3000 x 14% = 420; only the Qatari is in scope.
        $this->assertSame(420.0, (float) $run->amount);
        $this->assertSame(1, (int) $run->employees);
        $this->assertSame([[$this->pensionExpense, 420.0, 0.0, null], [$this->pensionPayable, 0.0, 420.0, null]], $this->lines($run->journal_entry_id));

        // Cap boundary: exactly at the cap, and no cap.
        $this->set([PayrollAccruals::PENSION_CAP => 'none']);
        $this->assertSame([], app(PayrollAccruals::class)->preview('pension', '2026-11')['ready']);   // payslip already in an active run
    }

    public function test_pension_needs_access_to_all_employees(): void
    {
        $this->set([PensionPreview::ENABLED => 'on', PensionPreview::NATIONALITIES => json_encode(['QA']), PensionPreview::EMPLOYER_RATE => '14', PayrollAccruals::PENSION_CAP => 'none',
            PayrollAccruals::PENSION_BASE => 'gross', PayrollAccruals::KEYS['pension_expense'] => (string) $this->pensionExpense, PayrollAccruals::KEYS['pension_payable'] => (string) $this->pensionPayable]);
        $this->assertSame([], app(PayrollAccruals::class)->blockers('pension'));
        $this->login($this->staff(['manage-payroll-posting', 'post-payroll-accruals', 'manage-employees', 'manage-own-employees']));
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Posting pension needs the right to see all employees.');
        app(PayrollAccruals::class)->preview('pension', '2026-11');
    }

    private function wpsSetup(): int
    {
        $this->set([
            WpsSif::SWITCH => 'on', WpsSif::EMPLOYER_EID => '10007230', WpsSif::PAYER_EID => '10007230', WpsSif::PAYER_BANK => 'QNB',
            WpsSif::PAYER_IBAN => 'QA87QNBA000000000000693123456', WpsSif::VERSION => '1',
            WpsSif::REASONS => json_encode([$this->deductionType => '03']), WpsSif::LOAN_REASON => '04', WpsSif::LEAVE_REASON => '01',
        ]);
        $payroll = $this->payroll('2026-11-30');
        $qid = $this->employee('Mustapha Abdullah');
        $visa = $this->employee('Aleksandr Popov', ['qid_number' => null, 'visa_id' => '222225522612', 'wps_bank_code' => 'CBQ', 'account_number' => 'QA86CBQA000000000000693123456']);
        $this->payslip($payroll, $qid['user'], ['deductions_breakdown' => '{}', 'total_deductions' => 0, 'total_loans' => 0, 'loans_breakdown' => '{}',
            'absent_day_deduction' => 0, 'absent_days' => 0, 'gross_pay' => 3500, 'net_pay' => 3500]);
        $this->payslip($payroll, $visa['user']);

        return $payroll;
    }

    public function test_wps_file_follows_the_published_layout(): void
    {
        $payroll = $this->wpsSetup();
        [$file, $content, $records, $total] = app(WpsSif::class)->build($payroll);

        $this->assertMatchesRegularExpression('/^SIF_10007230_QNB_\d{8}_\d{4}\.csv$/', $file);
        $this->assertSame(2, $records);
        $this->assertSame(6400.0, $total);
        $rows = explode("\r\n", rtrim($content, "\r\n"));
        $this->assertSame(implode(',', WpsSif::HEADER), $rows[0]);
        $header = explode(',', $rows[1]);
        $this->assertCount(11, $header);
        $this->assertSame(['10007230', '10007230', '', 'QNB', 'QA87QNBA000000000000693123456', '202611', '6400.00', '2', '1'],
            [$header[0], $header[3], $header[4], $header[5], $header[6], $header[7], $header[8], $header[9], $header[10]]);
        $this->assertSame(implode(',', WpsSif::RECORD), $rows[2]);
        $this->assertSame('000001,28412345678,,Mustapha Abdullah,QNB,QA12QNBA000000000000123456789,M,30,3500.00,3000.00,0.00,500.00,0.00,,,0,0,0,0,,,', $rows[3]);
        // Visa ID instead of QID; three deduction parts with different codes become 99 with notes.
        $r = str_getcsv($rows[4]);
        $this->assertCount(22, $r);
        $this->assertSame(['000002', '', '222225522612', 'Aleksandr Popov', 'CBQ'], array_slice($r, 0, 5));
        $this->assertSame(['M', '29', '2900.00', '3000.00', '0.00', '500.00', '600.00'], array_slice($r, 6, 7));
        $this->assertSame('99', $r[19]);
        $this->assertStringContainsString('Loan 300.00', $r[14]);
    }

    public function test_wps_file_refuses_missing_data_and_formula_text(): void
    {
        $payroll = $this->wpsSetup();
        $bad = $this->employee('=HYPERLINK("x")', ['qid_number' => null, 'visa_id' => null, 'wps_bank_code' => null]);
        $this->payslip($payroll, $bad['user']);
        try {
            app(WpsSif::class)->build($payroll);
            $this->fail('The file should be refused.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('visa ID', $e->getMessage());
            $this->assertStringContainsString('formula', $e->getMessage());
            $this->assertStringContainsString('bank short name', $e->getMessage());
        }
        $this->assertSame(0, DB::table('wps_exports')->where('payroll_id', $payroll)->count());
    }

    public function test_wps_export_is_audited_without_bank_numbers_and_guarded(): void
    {
        $payroll = $this->wpsSetup();
        $response = $this->get(route('double-entry.payroll-posting.wps-export', $payroll));
        $response->assertOk();
        $content = $response->getContent();
        $export = DB::table('wps_exports')->where('payroll_id', $payroll)->first();
        $this->assertSame(hash('sha256', $content), $export->sha256);
        $audit = json_encode(DB::table('audit_logs')->where('company_id', self::COMPANY)->orderByDesc('id')->limit(3)->get());
        $this->assertStringNotContainsString('693123456', $audit);
        $this->assertStringNotContainsString('123456789', $audit);

        // No permission, switched off, other company's payroll.
        $this->login($this->staff(['manage-payroll-posting']));
        $this->get(route('double-entry.payroll-posting.wps-export', $payroll))->assertForbidden();
        $this->login(User::findOrFail(self::COMPANY));
        $other = DB::table('payrolls')->insertGetId(['title' => 'Other', 'payroll_frequency' => 'monthly', 'pay_date' => '2026-11-30', 'creator_id' => self::OTHER, 'created_by' => self::OTHER]);
        $this->get(route('double-entry.payroll-posting.wps-export', $other))->assertNotFound();
        $this->set([WpsSif::SWITCH => 'off']);
        $this->get(route('double-entry.payroll-posting.wps-export', $payroll))->assertForbidden();
    }

    public function test_page_permissions_and_company_isolation(): void
    {
        $this->get(route('double-entry.payroll-posting.index'))->assertOk();
        $page = $this->get(route('double-entry.payroll-posting.index'))->getContent();
        $this->assertStringNotContainsString('QA12QNBA000000000000123456789', $page);

        $this->login($this->staff([]));
        $this->get(route('double-entry.payroll-posting.index'))->assertForbidden();
        $this->post(route('double-entry.payroll-posting.post', 'gratuity'), ['month' => '2026-11'])->assertForbidden();
        $this->post(route('double-entry.payroll-posting.reverse', 'pension'), ['month' => '2026-11', 'reason' => 'x'])->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        $foreign = DB::table('employees')->where('created_by', self::OTHER)->value('id')
            ?? DB::table('employees')->insertGetId(['employee_id' => 'G3-OTHER', 'user_id' => self::OTHER, 'creator_id' => self::OTHER, 'created_by' => self::OTHER]);
        $this->put(route('double-entry.payroll-posting.employee-wps', $foreign), ['visa_id' => 'ABC123'])->assertNotFound();
        $this->put(route('double-entry.payroll-posting.opening'), ['employee_id' => self::OTHER, 'amount' => 1, 'as_of' => '2026-01-01'])->assertSessionHasErrors('employee_id');
        $foreignAccount = DB::table('chart_of_accounts')->where('created_by', self::OTHER)->value('id');
        $this->put(route('double-entry.payroll-posting.settings'), ['expense' => $foreignAccount])->assertSessionHasErrors('expense');
    }
}
