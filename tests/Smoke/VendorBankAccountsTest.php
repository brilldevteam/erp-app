<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\VendorBankAccount;

/**
 * Finance phase 2 stage C2 (Shakir #20): vendor bank accounts with a trust step, locked once trusted, audited and masked.
 * See docs/plans/finance-phase-2-controls-plan.md.
 */
class VendorBankAccountsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private const DETAILS = ['bank_name' => 'C2 Bank', 'account_name' => 'C2 Supplies WLL', 'account_number' => '0123456789987', 'iban' => 'qa58 dohb 0000 1234 5678 9012 3456 7',
        'swift_code' => 'dohbqaqa', 'currency_code' => 'qar'];

    private function login(User $user): User
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    private function staff(array $permissions, int $company = self::COMPANY): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'C2 Staff '.uniqid(), 'email' => 'c2-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);

        return $user->fresh();
    }

    /** [vendors.id, users.id] */
    private function vendor(string $name, int $company = self::COMPANY): array
    {
        $userId = DB::table('users')->insertGetId(['name' => $name, 'email' => 'c2v-'.uniqid().'@example.test', 'password' => bcrypt(uniqid()), 'type' => 'vendor',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('vendors')->insertGetId(['user_id' => $userId, 'vendor_code' => 'C2-'.uniqid(), 'company_name' => $name, 'contact_person_name' => $name,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $userId];
    }

    private function account(int $vendorId): VendorBankAccount
    {
        return VendorBankAccount::where('vendor_id', $vendorId)->latest('id')->firstOrFail();
    }

    public function test_add_trust_lock_and_switch_off(): void
    {
        [$vendorId] = $this->vendor('C2 Supplies');
        $clerk = $this->login($this->staff(['manage-vendor-bank-accounts', 'trust-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), self::DETAILS)->assertSessionHasNoErrors();
        $account = $this->account($vendorId);
        $this->assertSame('QA58DOHB000012345678901234567', $account->iban);
        $this->assertSame('DOHBQAQA', $account->swift_code);
        $this->assertSame('QAR', $account->currency_code);
        $this->assertFalse($account->isTrusted());

        // The person who entered it cannot trust it, even with the right.
        $this->post(route('account.vendor-bank-accounts.trust', $account))->assertSessionHas('error');
        $this->assertFalse($account->fresh()->isTrusted());

        // Without the right: refused.
        $this->login($this->staff(['manage-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.trust', $account))->assertSessionHas('error');

        $checker = $this->login($this->staff(['trust-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.trust', $account))->assertSessionHas('success');
        $this->assertSame($checker->id, (int) $account->fresh()->trusted_by);

        // Trusted: the number is locked, the account name may change.
        $this->login($clerk);
        $this->put(route('account.vendor-bank-accounts.update', $account), ['account_number' => '5555666677778'] + self::DETAILS)->assertSessionHasErrors('account_number');
        $this->assertSame('0123456789987', $account->fresh()->account_number);
        $this->put(route('account.vendor-bank-accounts.update', $account), ['account_name' => 'C2 Supplies Trading'] + self::DETAILS)->assertSessionHasNoErrors();
        $this->assertTrue($account->fresh()->isTrusted());
        $this->assertSame('C2 Supplies Trading', $account->fresh()->account_name);

        // Switched off, then on again: it must be trusted again.
        $this->put(route('account.vendor-bank-accounts.active', $account), ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertFalse($account->fresh()->is_active);
        $this->put(route('account.vendor-bank-accounts.active', $account), ['is_active' => true])->assertSessionHasNoErrors();
        $this->assertTrue($account->fresh()->is_active);
        $this->assertFalse($account->fresh()->isTrusted());

        // The audit trail keeps only the last 4 digits.
        $logs = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'vendor_bank_account')->where('document_id', $account->id)->orderBy('id')->get();
        $this->assertSame(['created', 'approved', 'changed', 'changed', 'changed'], $logs->pluck('action')->all());
        $this->assertStringNotContainsString('0123456789987', $logs->pluck('new_values')->implode(' '));
        $this->assertStringContainsString('****9987', (string) $logs->first()->new_values);
    }

    public function test_untrusted_edit_resets_the_person_who_entered_it(): void
    {
        [$vendorId] = $this->vendor('C2 Edit');
        $first = $this->login($this->staff(['manage-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), self::DETAILS);
        $account = $this->account($vendorId);
        $second = $this->login($this->staff(['manage-vendor-bank-accounts', 'trust-vendor-bank-accounts']));
        $this->put(route('account.vendor-bank-accounts.update', $account), ['account_number' => '1111222233334'] + self::DETAILS)->assertSessionHasNoErrors();
        $this->assertSame($second->id, (int) $account->fresh()->entered_by);
        $this->post(route('account.vendor-bank-accounts.trust', $account))->assertSessionHas('error'); // changed it, so cannot trust
        $this->login($first->fresh());
        $this->assertFalse($account->fresh()->isTrusted());
    }

    public function test_validation_permissions_and_company_isolation(): void
    {
        [$vendorId] = $this->vendor('C2 Valid');
        $other = (int) DB::table('users')->where('type', 'company')->where('id', '!=', self::COMPANY)->value('id');
        [$foreignVendor] = $this->vendor('C2 Foreign', $other);
        $this->login($this->staff(['manage-vendor-bank-accounts', 'trust-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), ['iban' => 'not an iban', 'swift_code' => 'XX'] + self::DETAILS)->assertSessionHasErrors(['iban', 'swift_code']);
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), ['account_number' => ''] + self::DETAILS)->assertSessionHasErrors('account_number');
        $this->post(route('account.vendor-bank-accounts.store', $foreignVendor), self::DETAILS)->assertNotFound();

        $foreign = VendorBankAccount::create(['created_by' => $other, 'vendor_id' => $foreignVendor, 'entered_by' => null] + self::DETAILS);
        $this->post(route('account.vendor-bank-accounts.trust', $foreign))->assertNotFound();
        $this->put(route('account.vendor-bank-accounts.update', $foreign), self::DETAILS)->assertNotFound();
        $this->put(route('account.vendor-bank-accounts.active', $foreign), ['is_active' => false])->assertNotFound();

        $this->login($this->staff(['manage-double-entry-reports']));
        $this->get(route('account.vendor-bank-accounts.index'))->assertForbidden();
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), self::DETAILS)->assertForbidden();
    }

    public function test_trust_only_user_sees_masked_numbers_on_the_page(): void
    {
        [$vendorId] = $this->vendor('C2 Mask');
        $this->login($this->staff(['manage-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.store', $vendorId), self::DETAILS);
        $this->login($this->staff(['trust-vendor-bank-accounts']));
        $page = $this->get(route('account.vendor-bank-accounts.index', ['search' => 'C2 Mask']))->assertOk()->viewData('page')['props'];
        $row = collect($page['vendors']['data'])->firstWhere('id', $vendorId);
        $this->assertSame('••••9987', $row['accounts'][0]['account_number']);
        $this->assertTrue($row['accounts'][0]['can_trust']);
    }

    public function test_payment_run_shows_the_trusted_account_masked(): void
    {
        [$vendorId, $vendorUser] = $this->vendor('C2 Run Vendor');
        DB::table('purchase_invoices')->insert(['invoice_number' => 'C2RB-'.uniqid(), 'invoice_date' => '2031-01-10', 'due_date' => '2031-02-10',
            'vendor_id' => $vendorUser, 'subtotal' => 50, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 50,
            'paid_amount' => 0, 'balance_amount' => 50, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->login(User::findOrFail(self::COMPANY));
        $row = fn () => collect($this->getJson(route('double-entry.reports.finance.show', ['report' => 'payment-run']))->assertOk()->json('rows'))->firstWhere('number', DB::table('purchase_invoices')->where('vendor_id', $vendorUser)->value('invoice_number'));
        $this->assertSame('No bank account', $row()['vendor_bank']);

        $this->post(route('account.vendor-bank-accounts.store', $vendorId), self::DETAILS);
        $this->assertSame('Not trusted yet: C2 Bank ••••9987', $row()['vendor_bank']);
        $this->login($this->staff(['trust-vendor-bank-accounts']));
        $this->post(route('account.vendor-bank-accounts.trust', $this->account($vendorId)))->assertSessionHas('success');
        $this->login(User::findOrFail(self::COMPANY));
        $this->assertSame('C2 Bank ••••9987', $row()['vendor_bank']);
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'payment-run']))->assertOk();
    }
}
