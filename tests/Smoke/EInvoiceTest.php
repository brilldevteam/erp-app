<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Events\UpdateCustomer;
use Workdo\Account\Models\Customer;

/** E-Invoice: the download follows invoice access, and its settings form saves only its own settings. */
class EInvoiceTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $staff = User::forceCreate(['name' => 'E Staff', 'email' => 'einvoice-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', $permissions)->get());
        $this->signIn($staff);

        return $staff;
    }

    private function invoice(): SalesInvoice
    {
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->whereHas('customerDetails')->firstOrFail();
        $invoice->customerDetails->forceFill(['electronic_address' => '123', 'electronic_address_scheme' => '0088'])->save();

        return $invoice;
    }

    public function test_download_sends_only_what_the_file_needs(): void
    {
        $data = $this->getJson(route('invoice.download', $this->invoice()->id))->assertOk()->json();
        $this->assertArrayNotHasKey('items', $data['invoice']);
        $this->assertEqualsCanonicalizing(['company_name', 'contact_person_name', 'billing_address', 'electronic_address', 'electronic_address_scheme'], array_keys($data['customer']));

        $other = SalesInvoice::where('created_by', '!=', self::COMPANY)->firstOrFail();
        $this->getJson(route('invoice.download', $other->id))->assertNotFound();
    }

    public function test_download_follows_invoice_access(): void
    {
        $invoice = $this->invoice();
        $url = route('invoice.download', $invoice->id);

        $this->staff(['view-sales-invoices', 'manage-any-sales-invoices']);
        $this->getJson($url)->assertForbidden();

        $staff = $this->staff(['view-sales-invoices', 'manage-own-sales-invoices', 'manage-einvoice']);
        $this->getJson($url)->assertForbidden();
        $invoice->forceFill(['creator_id' => $staff->id])->save();
        $this->getJson($url)->assertOk();
    }

    public function test_settings_form_saves_only_einvoice_settings(): void
    {
        $fields = ['electronic_address' => 'a', 'company_id' => 'b', 'electronic_address_schema' => 'c', 'company_id_schema' => 'd'];
        $this->post(route('einvoice.settings.store'), ['settings' => $fields + ['zz_other_setting' => 'x']])->assertSessionHas('success');
        $this->assertDatabaseHas('settings', ['key' => 'electronic_address', 'value' => 'a', 'created_by' => self::COMPANY]);
        $this->assertDatabaseMissing('settings', ['key' => 'zz_other_setting']);
    }

    public function test_updating_a_customer_without_the_fields_keeps_them(): void
    {
        $customer = $this->invoice()->customerDetails;
        UpdateCustomer::dispatch(new Request(['company_name' => 'x']), $customer);
        $this->assertSame('123', Customer::find($customer->id)->electronic_address);
        UpdateCustomer::dispatch(new Request(['electronic_address' => '456']), $customer);
        $this->assertSame('456', Customer::find($customer->id)->electronic_address);
    }
}
