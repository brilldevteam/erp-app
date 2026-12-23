<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Account Statement, Account Balance and Cash Flow: the data, print and Excel endpoints check their own
 * view-* / print-* permission on the server, not only in the menu. Fixture users are rolled back.
 */
class ClassicReportPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const OTHER_ACCOUNT = 1071; // Aadhil's Accounts Receivable, with posted journals

    private const REPORTS = [
        'account-statement' => ['view-account-statement', 'print-account-statement'],
        'account-balance' => ['view-account-balance', 'print-account-balance'],
        'cash-flow' => ['view-cash-flow', 'print-cash-flow'],
    ];

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Report Staff', 'email' => 'rep-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        if ($permissions !== []) {
            $staff->givePermissionTo($permissions);
        }

        return $staff->fresh();
    }

    private function url(string $report, string $suffix = ''): string
    {
        return route('double-entry.reports.'.$report.$suffix, ['account_id' => 1572, 'from_date' => '2021-01-01', 'to_date' => '2026-12-31', 'as_of_date' => '2026-12-31']);
    }

    public function test_logged_in_user_without_permission_is_refused_on_every_endpoint(): void
    {
        // Even with the general report right, each report needs its own permission.
        $this->signIn($this->staff(['manage-double-entry-reports']));
        foreach (array_keys(self::REPORTS) as $report) {
            foreach (['', '.print', '.excel'] as $suffix) {
                $this->getJson($this->url($report, $suffix))->assertForbidden();
            }
        }
    }

    public function test_view_right_opens_data_only_and_print_right_opens_print_and_excel(): void
    {
        foreach (self::REPORTS as $report => [$view, $print]) {
            $this->signIn($this->staff([$view]));
            $this->getJson($this->url($report))->assertOk();
            $this->getJson($this->url($report, '.print'))->assertForbidden();
            $this->getJson($this->url($report, '.excel'))->assertForbidden();

            $this->signIn($this->staff([$print]));
            $this->getJson($this->url($report))->assertForbidden();
            $this->get($this->url($report, '.print'))->assertOk();
            $this->get($this->url($report, '.excel'))->assertOk();
        }
    }

    public function test_company_owner_works_and_cannot_read_another_company_account(): void
    {
        $this->signIn(User::findOrFail(self::COMPANY));
        foreach (array_keys(self::REPORTS) as $report) {
            $this->getJson($this->url($report))->assertOk();
            $this->get($this->url($report, '.print'))->assertOk();
            $this->get($this->url($report, '.excel'))->assertOk();
        }

        // Another company's account id is refused (404) on data, print and Excel, and nothing of it comes back.
        $other = DB::table('chart_of_accounts')->where('id', self::OTHER_ACCOUNT)->first();
        $this->assertSame(self::OTHER_COMPANY, (int) $other->created_by, 'fixture belongs to the other company');
        $params = ['account_id' => self::OTHER_ACCOUNT, 'from_date' => '2021-01-01', 'to_date' => '2026-12-31'];
        foreach (['', '.print', '.excel'] as $suffix) {
            $response = $this->getJson(route('double-entry.reports.account-statement'.$suffix, $params));
            $this->assertContains($response->status(), [403, 404, 422], "account-statement$suffix refuses the other company account");
        }
        $own = $this->getJson($this->url('account-statement'))->assertOk()->json();
        $this->assertNotContains(self::OTHER_ACCOUNT, array_column($own['accounts'], 'id'), 'account list is company-scoped');
    }
}
