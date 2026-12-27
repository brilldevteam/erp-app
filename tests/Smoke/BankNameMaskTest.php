<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Bank numbers inside GL, bank and account names are hidden from report-only users in every finance report and
 * drill-down (JSON, print, Excel). Uses Brill's bank GL (id 1572), whose name carries a full account number,, linked to
 * bank records created by the company. Fixture users are made inside the test transaction and rolled back.
 */
class BankNameMaskTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const GL = 1572;
    private string $number = '';

    private const REPORTS = ['cash-position', 'bank-reconciliation', 'cash-flow-indirect', 'reconciliation-summary', 'payments-made'];

    protected function setUp(): void
    {
        parent::setUp();
        // The number is read from the local data, so it is never written into the repository.
        preg_match('/\d{6,}/', (string) DB::table('chart_of_accounts')->where('id', self::GL)->value('account_name'), $m);
        $this->assertNotEmpty($m, 'fixture account name carries a number');
        $this->number = $m[0];
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Mask Staff', 'email' => 'mask-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo($permissions);

        return $staff->fresh();
    }

    /** Every output a report-only user can open that may carry the bank GL name. */
    private function outputs(): array
    {
        $out = [];
        $dates = ['from_date' => '2021-01-01', 'to_date' => '2026-12-31', 'as_of_date' => '2026-12-31'];
        foreach (self::REPORTS as $key) {
            $params = ['report' => $key] + $dates;
            $out["$key json"] = json_encode($this->getJson(route('double-entry.reports.finance.show', $params))->assertOk()->json(), JSON_UNESCAPED_UNICODE);
            $out["$key print"] = $this->get(route('double-entry.reports.finance.print', $params))->assertOk()->getContent();
            $file = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk()->baseResponse->getFile()->getPathname();
            $out["$key excel"] = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);
        }
        $out['ledger drill'] = json_encode($this->getJson(route('double-entry.reports.drill',
            ['kind' => 'ledger', 'accounts' => (string) self::GL, 'to' => '2026-12-31']))->assertOk()->json(), JSON_UNESCAPED_UNICODE);
        $journal = (int) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('i.account_id', self::GL)->where('j.created_by', self::COMPANY)->max('j.id');
        $out['journal drill'] = json_encode($this->getJson(route('double-entry.reports.drill.journal', ['id' => $journal]))->assertOk()->json(), JSON_UNESCAPED_UNICODE);

        return $out;
    }

    public function test_report_only_user_never_receives_the_number(): void
    {
        $this->signIn($this->staff(['manage-double-entry-reports']));
        $all = '';
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString($this->number, $text, "$output hides the bank number");
            $all .= $text;
        }
        $this->assertStringContainsString('••••'.substr($this->number, -4), $all, 'masked label keeps code, bank and last four');
    }

    public function test_bank_rights_show_the_full_name_and_follow_permission_changes(): void
    {
        $staff = $this->staff(['manage-double-entry-reports', 'manage-bank-accounts', 'manage-any-bank-accounts']);
        $this->signIn($staff);
        $outputs = $this->outputs();
        foreach (['cash-position json', 'cash-position print', 'cash-position excel', 'ledger drill', 'journal drill'] as $output) {
            $this->assertStringContainsString($this->number, $outputs[$output], "$output shows the full name");
        }

        // Own scope only: the company created these bank records, not this user, so the name is masked.
        $staff->revokePermissionTo('manage-any-bank-accounts');
        $staff->givePermissionTo('manage-own-bank-accounts');
        $this->signIn($staff->fresh());
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString($this->number, $text, "$output masked after the any-scope is removed");
        }
    }

    public function test_company_owner_sees_full_name_and_other_company_never_reaches_it(): void
    {
        $this->signIn(User::findOrFail(self::COMPANY));
        $outputs = $this->outputs();
        $this->assertStringContainsString($this->number, $outputs['ledger drill'], 'owner sees the full ledger name');
        $this->assertStringContainsString($this->number, $outputs['cash-position excel'], 'owner sees the full Excel name');

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $ledger = $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => (string) self::GL, 'to' => '2026-12-31']));
        $this->assertStringNotContainsString($this->number, $ledger->getContent(), 'other company ledger drill');
        $journal = (int) DB::table('journal_entry_items')->where('account_id', self::GL)->max('journal_entry_id');
        $this->assertStringNotContainsString($this->number, $this->getJson(route('double-entry.reports.drill.journal', ['id' => $journal]))->getContent(), 'other company journal drill');
    }

    /** Sweep: no finance report sends the number to a report-only user, with provisional features open or locked. */
    public function test_no_finance_report_json_leaks_the_number_to_a_report_only_user(): void
    {
        $this->signIn($this->staff(['manage-double-entry-reports']));
        $dates = ['from_date' => '2021-01-01', 'to_date' => '2026-12-31', 'as_of_date' => '2026-12-31'];
        $checked = 0;
        foreach (array_keys(\Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry::definitions()) as $key) {
            $response = $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $dates));
            if ($response->status() !== 200) {
                continue;
            }
            $this->assertStringNotContainsString($this->number, $response->getContent(), "$key hides the bank number");
            $checked++;
        }
        $this->assertGreaterThan(40, $checked, 'most finance reports were opened');
    }
}
