<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cash Position shows a bank account number in full only to a user who may already see that bank account on the
 * Bank Accounts page. The finance-report right alone shows the last four characters, in JSON, print and Excel.
 * Fixture rows are made inside the test transaction and rolled back.
 */
class CashPositionBankNumberTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const KEY = 'cash-position';
    private const NUMBER = 'QA9988776655';
    private const OTHER_NUMBER = 'QAOTHER123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->bank(self::COMPANY, self::NUMBER, self::COMPANY);
        $this->bank(self::OTHER_COMPANY, self::OTHER_NUMBER, self::OTHER_COMPANY);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function bank(int $company, string $number, int $creator): int
    {
        return DB::table('bank_accounts')->insertGetId([
            'account_number' => $number, 'account_name' => 'QA mask account', 'bank_name' => 'QA Bank',
            'account_type' => '0', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1,
            'creator_id' => $creator, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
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

    /** The report as JSON, print HTML and Excel cell text. */
    private function outputs(): array
    {
        $json = json_encode($this->getJson(route('double-entry.reports.finance.show', ['report' => self::KEY]))->assertOk()->json(), JSON_UNESCAPED_UNICODE);
        $print = $this->get(route('double-entry.reports.finance.print', ['report' => self::KEY]))->assertOk()->getContent();
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => self::KEY]))->assertOk();
        $excel = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(), JSON_UNESCAPED_UNICODE);

        return ['screen' => $json, 'print' => $print, 'excel' => $excel];
    }

    private function assertMasked(string $why): void
    {
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString(self::NUMBER, $text, "$output: $why");
            $this->assertStringContainsString('6655', $text, "$output shows the last four: $why");
            $this->assertStringNotContainsString(self::OTHER_NUMBER, $text, "$output: other company bank never shown");
        }
    }

    private function assertFull(string $why): void
    {
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString(self::NUMBER, $text, "$output: $why");
            $this->assertStringNotContainsString(self::OTHER_NUMBER, $text, "$output: other company bank never shown");
        }
    }

    public function test_report_right_alone_sees_masked_number_in_every_output(): void
    {
        $this->signIn($this->staff(['manage-double-entry-reports']));
        $this->assertMasked('report right only');
    }

    public function test_bank_account_rights_show_the_full_number_and_follow_permission_changes(): void
    {
        $staff = $this->staff(['manage-double-entry-reports', 'manage-bank-accounts', 'manage-any-bank-accounts']);
        $this->signIn($staff);
        $this->assertFull('may see every bank account');

        // The right is taken away: the next report masks the number again.
        $staff->revokePermissionTo('manage-any-bank-accounts');
        $this->signIn($staff->fresh());
        $this->assertMasked('bank right revoked');

        // Own bank accounts only: full number for the account this user created, masked for the others.
        $staff->givePermissionTo('manage-own-bank-accounts');
        $this->bank(self::COMPANY, 'QAOWN44443333', $staff->id);
        $this->signIn($staff->fresh());
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringContainsString('QAOWN44443333', $text, "$output: own bank account in full");
            $this->assertStringNotContainsString(self::NUMBER, $text, "$output: bank of another user masked");
        }
    }

    public function test_company_owner_sees_full_number_and_never_another_company(): void
    {
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->assertFull('company owner');

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        foreach ($this->outputs() as $output => $text) {
            $this->assertStringNotContainsString(self::NUMBER, $text, "$output: other company bank never shown");
            $this->assertStringNotContainsString('6655', $text, "$output: not even the last four");
            $this->assertStringContainsString(self::OTHER_NUMBER, $text, "$output: own bank shown");
        }
    }

    public function test_numbers_inside_account_and_gl_names_follow_the_same_rule(): void
    {
        DB::table('bank_accounts')->insert([
            'account_number' => 'QANAMED1', 'account_name' => 'QA Saving 7766554433', 'bank_name' => 'QA Bank 99887766',
            'account_type' => '0', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Brill's bank GL account (id 1572) also carries a full number in its name; read from the data, not written here.
        preg_match('/\d{6,}/', (string) DB::table('chart_of_accounts')->where('id', 1572)->value('account_name'), $m);
        $gl = $m[0];

        $this->signIn($this->staff(['manage-double-entry-reports']));
        foreach ($this->outputs() as $output => $text) {
            foreach (['7766554433', '99887766', $gl] as $number) {
                $this->assertStringNotContainsString($number, $text, "$output hides $number in a name");
            }
            $this->assertStringContainsString('4433', $text, "$output keeps the last four of the name");
            $this->assertStringContainsString('1010 - QIB - ', $text, "$output keeps the account code and the rest of the name");
        }

        $this->signIn($this->staff(['manage-double-entry-reports', 'manage-bank-accounts', 'manage-any-bank-accounts']));
        foreach ($this->outputs() as $output => $text) {
            foreach (['QA Saving 7766554433', 'QA Bank 99887766', '1010 - ' . preg_replace('/\d{6,}/', $gl, (string) DB::table('chart_of_accounts')->where('id', 1572)->value('account_name'))] as $name) {
                $this->assertStringContainsString($name, $text, "$output shows the full name to an authorised user");
            }
        }
    }
}
