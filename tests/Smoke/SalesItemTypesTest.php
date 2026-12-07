<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Quotation\Models\SalesQuotation;

/** Staff with only the Services permission make service invoices and quotations, never product ones. */
class SalesItemTypesTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private function staff(array $permissions): User
    {
        $staff = User::forceCreate(['name' => 'Sales Staff', 'email' => 'sales-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', array_merge(['create-sales-invoices', 'create-quotations', 'duplicate-quotations'], $permissions))->get());
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);

        return $staff;
    }

    public function test_services_only_staff_go_straight_to_the_service_form(): void
    {
        $this->staff(['manage-services', 'create-services']);
        foreach (['sales-invoices', 'quotations'] as $name) {
            $this->get(route("$name.create", ['type' => 'product', 'customer_id' => 9]))->assertRedirect(route("$name.create", ['type' => 'service', 'customer_id' => 9]));
            $this->get(route("$name.create"))->assertRedirect(route("$name.create", ['type' => 'service']));
            $this->get(route("$name.create", ['type' => 'service']))->assertOk();
            $this->post(route("$name.store"), ['type' => 'product'])->assertSessionHasErrors('type');
            $this->post(route("$name.store"), ['type' => 'service'])->assertSessionDoesntHaveErrors('type');
        }

        $invoice = SalesInvoice::where('created_by', self::COMPANY)->where('type', 'product')->firstOrFail();
        $count = SalesInvoice::count();
        $this->post(route('sales-invoices.duplicate', $invoice->id))->assertSessionHas('error');
        $this->assertSame($count, SalesInvoice::count());
    }

    public function test_an_invoice_from_a_quotation_may_only_have_the_quotations_type(): void
    {
        $this->staff(['manage-services', 'convert-to-invoice-quotations']);
        $quotation = SalesQuotation::firstOrFail()->replicate(['quotation_number']);
        $quotation->forceFill(['type' => 'service', 'created_by' => self::COMPANY])->save();

        $store = fn ($id) => $this->post(route('sales-invoices.store'), ['type' => 'product', 'quotation_id' => $id]);
        $store($quotation->id)->assertSessionHasErrors('type');
        $quotation->forceFill(['type' => 'product'])->save();
        $store($quotation->id)->assertSessionDoesntHaveErrors('type');
        $quotation->forceFill(['created_by' => 664])->save();
        $store($quotation->id)->assertSessionHasErrors('type');
        $store('abc')->assertSessionHasErrors('type');
    }

    public function test_products_only_staff_get_the_product_form(): void
    {
        $this->staff(['manage-products']);
        foreach (['sales-invoices', 'quotations'] as $name) {
            $this->get(route("$name.create", ['type' => 'service']))->assertRedirect(route("$name.create", ['type' => 'product']));
            $this->get(route("$name.create"))->assertOk();
        }
    }

    public function test_both_or_neither_permission_keeps_both_choices(): void
    {
        foreach ([['manage-products', 'manage-services'], []] as $permissions) {
            $this->staff($permissions);
            foreach (['sales-invoices', 'quotations'] as $name) {
                foreach (['product', 'service'] as $type) {
                    $this->get(route("$name.create", ['type' => $type]))->assertOk();
                    $this->post(route("$name.store"), ['type' => $type])->assertSessionDoesntHaveErrors('type');
                }
            }
        }
    }
}
