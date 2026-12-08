<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Workdo\Quotation\Models\QuotationSalesperson;
use Workdo\Quotation\Models\SalesQuotation;
use Workdo\Quotation\Models\SalesQuotationItem;

/** Quotations: people reach only the quotations they may see, new versions, and the board. */
class QuotationTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private User $company;
    private User $client;
    private User $otherClient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company     = User::findOrFail(self::COMPANY);
        $this->client      = $this->person('client');
        $this->otherClient = $this->person('client');
    }

    private function person(string $type): User
    {
        return User::forceCreate(['name' => 'Quotation ' . $type, 'email' => 'qt-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => $type,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()])->fresh();
    }

    private function as(User $user, ?array $permissions = null): void
    {
        if ($permissions !== null) {
            Gate::before(fn ($person, $ability) => (int) $person->id === (int) $user->id ? in_array($ability, $permissions, true) : null);
        }
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/quotations');
    }

    private function quotation(array $values = []): SalesQuotation
    {
        $quotation = new SalesQuotation();
        $quotation->forceFill(array_merge(['quotation_number' => 'QT-T-' . uniqid(), 'type' => 'service', 'quotation_date' => '2026-12-01', 'due_date' => '2026-12-31',
            'customer_id' => $this->client->id, 'status' => 'sent', 'subtotal' => 100, 'total_amount' => 100, 'base_amount' => 100, 'currency_code' => company_setting('defaultCurrency', self::COMPANY) ?: 'USD',
            'exchange_rate' => 1, 'revision_number' => 1, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY], $values))->save();
        (new SalesQuotationItem())->forceFill(['quotation_id' => $quotation->id, 'item_name' => 'Design', 'quantity' => 1, 'unit_price' => 100])->save();

        return $quotation->fresh();
    }

    private const CLIENT = ['manage-quotations', 'manage-own-quotations', 'view-quotations', 'print-quotations', 'approve-quotations', 'reject-quotations'];

    public function test_a_client_cannot_decide_or_print_another_clients_quotation(): void
    {
        $quotation = $this->quotation(['customer_id' => $this->otherClient->id]);

        $this->as($this->client, self::CLIENT);
        $this->post(route('quotations.approve', $quotation->id))->assertSessionHas('error');
        $this->post(route('quotations.reject', $quotation->id))->assertSessionHas('error');
        $this->get(route('quotations.print', $quotation->id))->assertRedirect();
        $this->get(route('quotations.show', $quotation->id))->assertRedirect();
        $this->assertSame('sent', $quotation->fresh()->status);
    }

    public function test_a_client_sees_and_accepts_their_own_quotation_but_not_a_draft(): void
    {
        $quotation = $this->quotation();
        $draft = $this->quotation(['status' => 'draft']);

        $this->as($this->client, self::CLIENT);
        $this->get(route('quotations.show', $quotation->id))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('quotation.id', $quotation->id)->missing('quotation.customer.password_hash')->missing('quotation.customer.created_by'));
        $this->get(route('quotations.print', $quotation->id))->assertOk();
        $this->get(route('quotations.show', $draft->id))->assertRedirect();
        $this->get(route('quotations.print', $draft->id))->assertRedirect();
        $this->get(route('quotations.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('customers', [])->has('quotations.data', 1));
        $this->post(route('quotations.approve', $quotation->id))->assertSessionHas('success');
        $this->assertSame('accepted', $quotation->fresh()->status);
    }

    public function test_staff_with_manage_own_cannot_touch_somebody_elses_quotation(): void
    {
        $draft = $this->quotation(['status' => 'draft']);
        $sent  = $this->quotation();
        $count = SalesQuotation::count();

        $this->as($this->person('staff'), ['manage-quotations', 'manage-own-quotations', 'edit-quotations', 'delete-quotations', 'sent-quotations', 'duplicate-quotations',
            'create-quotations-revision', 'convert-to-invoice-quotations', 'create-sales-invoices']);
        $this->delete(route('quotations.destroy', $draft->id))->assertSessionHas('error');
        $this->post(route('quotations.sent', $draft->id))->assertSessionHas('error');
        $this->post(route('quotations.duplicate', $draft->id))->assertSessionHas('error');
        $this->post(route('quotations.create-revision', $sent->id))->assertSessionHas('error');
        $this->get(route('quotations.convert-to-invoice', $sent->id))->assertSessionHas('error');
        $this->assertSame('draft', $draft->fresh()->status);
        $this->assertSame($count, SalesQuotation::count());
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $accepted = $this->quotation(['status' => 'accepted']);
        $draft = $this->quotation(['status' => 'draft']);

        $this->as($this->company);
        $this->delete(route('quotations.destroy', $accepted->id))->assertSessionHas('error');
        $this->delete(route('quotations.destroy', $draft->id))->assertSessionHas('success');
        $this->assertNotNull($accepted->fresh());
        $this->assertNull($draft->fresh());
    }

    public function test_a_new_version_is_saved_only_when_the_form_is_submitted(): void
    {
        $quotation = $this->quotation();
        $salesperson = QuotationSalesperson::forceCreate(['name' => 'Seller', 'is_active' => true, 'created_by' => self::COMPANY]);
        $count = SalesQuotation::count();

        $this->as($this->company);
        $this->post(route('quotations.create-revision', $quotation->id))->assertRedirect(route('quotations.edit', ['quotation' => $quotation->id, 'revision' => 1]));
        $this->get(route('quotations.edit', ['quotation' => $quotation->id, 'revision' => 1]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('isCreatingRevision', true)->where('quotation.due_date', '2026-12-31'));
        $this->get(route('quotations.edit', $quotation->id))->assertRedirect();
        $this->assertSame($count, SalesQuotation::count());

        $input = ['invoice_date' => '2026-12-05', 'due_date' => '2026-12-20', 'currency_code' => $quotation->currency_code, 'exchange_rate' => 1, 'customer_id' => $this->client->id,
            'salesperson_id' => $salesperson->id, 'terms' => 'Our terms', 'items' => [['item_name' => 'Design', 'quantity' => 2, 'unit_price' => 80]]];
        $this->put(route('quotations.update', $quotation->id), $input)->assertSessionHas('error');
        $this->put(route('quotations.update', $quotation->id), $input + ['is_creating_revision' => true])->assertSessionHasNoErrors()->assertSessionHas('success');

        $revision = SalesQuotation::where('parent_quotation_id', $quotation->id)->firstOrFail();
        $this->assertSame([2, 'draft', 'service', '160.00', 'Our terms'], [(int) $revision->revision_number, $revision->status, $revision->type, $revision->total_amount, $revision->terms]);
        $this->assertNotSame($quotation->quotation_number, $revision->quotation_number);
        $this->assertCount(1, $revision->items);
        $this->assertSame(['sent', '100.00'], [$quotation->fresh()->status, $quotation->fresh()->total_amount]);
    }

    public function test_the_board_shows_open_quotations_by_status(): void
    {
        $sent = $this->quotation();
        $this->quotation(['converted_to_invoice' => true]);

        $this->as($this->company);
        $this->get(route('quotations.index', ['view' => 'board', 'search' => $sent->quotation_number]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('board', 4)->where('board.1.status', 'sent')->where('board.1.count', 1)
                ->where('board.1.total', fn ($total) => (float) $total === 100.0)->where('board.1.quotations.0.id', $sent->id));
        $this->get(route('quotations.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('board', null));
    }
}
