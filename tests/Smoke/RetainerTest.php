<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\Retainer\Models\RetainerPaymentAllocation;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\SalesRetainerItem;
use Workdo\Retainer\Models\SalesRetainerPayment;

/** Retainers and their payments: who reaches what, and no money counted twice. */
class RetainerTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const CLIENT  = ['manage-retainer', 'manage-own-retainer', 'view-retainer', 'print-retainer', 'accept-retainer', 'reject-retainer',
        'manage-retainer-payments', 'manage-own-retainer-payments', 'view-retainer-payments'];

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
        return User::forceCreate(['name' => 'Retainer ' . $type, 'email' => 'rt-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => $type,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()])->fresh();
    }

    private function as(User $user, ?array $permissions = null): void
    {
        if ($permissions !== null) {
            Gate::before(fn ($person, $ability) => (int) $person->id === (int) $user->id ? in_array($ability, $permissions, true) : null);
        }
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/retainers');
    }

    private function retainer(array $values = []): SalesRetainer
    {
        $retainer = (new SalesRetainer())->forceFill(array_merge(['retainer_number' => 'RET-T-' . uniqid(), 'retainer_date' => '2026-12-01', 'due_date' => '2027-12-31',
            'customer_id' => $this->client->id, 'status' => 'sent', 'subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'paid_amount' => 0, 'balance_amount' => 100,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY], $values));
        $retainer->save();

        return $retainer->fresh();
    }

    private function payment(SalesRetainer $retainer, float $amount): SalesRetainerPayment
    {
        $payment = (new SalesRetainerPayment())->forceFill(['payment_number' => 'RP-T-' . uniqid(), 'payment_date' => '2026-12-01', 'customer_id' => $retainer->customer_id,
            'bank_account_id' => BankAccount::where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id'), 'payment_amount' => $amount, 'status' => 'pending',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $payment->save();
        RetainerPaymentAllocation::create(['payment_id' => $payment->id, 'retainer_id' => $retainer->id, 'allocated_amount' => $amount, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

        return $payment->fresh();
    }

    public function test_a_client_cannot_reach_another_clients_retainer_or_a_draft(): void
    {
        $other = $this->retainer(['customer_id' => $this->otherClient->id]);
        $draft = $this->retainer(['status' => 'draft']);
        $own   = $this->retainer();

        $this->as($this->client, self::CLIENT);
        $this->post(route('retainers.accept', $other))->assertSessionHas('error');
        $this->post(route('retainers.reject', $other))->assertSessionHas('error');
        $this->get(route('retainers.print', $other))->assertRedirect();
        $this->get(route('retainers.print', $draft))->assertRedirect();
        $this->get(route('retainers.show', $draft))->assertRedirect();
        $this->assertSame('sent', $other->fresh()->status);

        $this->get(route('retainers.print', $own))->assertOk();
        $this->post(route('retainers.accept', $own))->assertSessionHas('success');
    }

    public function test_own_staff_cannot_change_other_peoples_retainers(): void
    {
        $staff = $this->person('staff');
        $draft = $this->retainer(['status' => 'draft']);

        $this->as($staff, ['manage-retainer', 'manage-own-retainer', 'edit-retainer', 'delete-retainer', 'sent-retainer', 'duplicate-retainer', 'convert-to-invoice-retainer',
            'manage-retainer-payments', 'manage-own-retainer-payments', 'delete-retainer-payments', 'cleared-retainer-payments']);
        $this->delete(route('retainers.destroy', $draft));
        $this->post(route('retainers.sent', $draft));
        $count = SalesRetainer::where('created_by', self::COMPANY)->count();
        $this->post(route('retainers.duplicate', $draft))->assertSessionHas('error');
        $this->assertSame($count, SalesRetainer::where('created_by', self::COMPANY)->count());
        $this->assertSame('draft', $draft->fresh()->status);

        $payment = $this->payment($this->retainer(['status' => 'accepted']), 10);
        $this->delete(route('retainer-payments.destroy', $payment))->assertSessionHas('error');
        $this->patch(route('retainer-payments.update-status', $payment), ['status' => 'cleared'])->assertSessionHas('error');
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $this->as($this->company);
        $paid = $this->retainer(['status' => 'paid', 'paid_amount' => 100, 'balance_amount' => 0]);
        $this->delete(route('retainers.destroy', $paid))->assertSessionHas('error');
        $this->assertNotNull($paid->fresh());
        $draft = $this->retainer(['status' => 'draft']);
        $this->delete(route('retainers.destroy', $draft))->assertSessionHas('success');
        $this->assertNull($draft->fresh());
    }

    public function test_clients_do_not_get_the_customer_and_bank_lists(): void
    {
        $this->as($this->client, self::CLIENT);
        $this->get(route('retainers.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('customers', []));
        $this->get(route('retainer-payments.index', ['sort' => 'nothing)', 'direction' => 'x']))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('customers', [])->where('bankAccounts', []));
    }

    public function test_the_list_counts_and_the_overdue_filter(): void
    {
        $late  = $this->retainer(['status' => 'accepted', 'due_date' => '2026-01-01']);
        $draft = $this->retainer(['status' => 'draft', 'due_date' => '2026-01-01']);

        $this->as($this->company);
        foreach (['list' => [], 'bad date' => ['date_range' => 'x - y'], 'bad sort' => ['sort' => 'x', 'direction' => 'x']] as $query) {
            $this->get(route('retainers.index', $query))->assertOk();
        }
        $this->get(route('retainers.index', ['status' => 'overdue', 'customer_id' => $this->client->id]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('stats.overdue_count', 1)->where('stats.draft_count', 1)->where('stats.total_count', 2)
            ->has('retainers.data', 1)->where('retainers.data.0.id', $late->id)->where('retainers.data.0.due_date', '2026-01-01')->missing('retainers.data.0.customer.email'));
        $this->assertNotNull($draft);
    }

    public function test_payment_amount_is_the_sum_of_the_retainers_and_keeps_the_bank(): void
    {
        $retainer = $this->retainer(['status' => 'accepted']);
        $bank     = BankAccount::where('created_by', self::COMPANY)->where('is_active', true)->value('id');

        $this->as($this->company);
        $this->post(route('retainer-payments.store'), ['payment_date' => '2026-12-01', 'customer_id' => $this->client->id, 'bank_account_id' => $bank, 'payment_amount' => 9999,
            'allocations' => [['retainer_id' => $retainer->id, 'amount' => 40]]])->assertSessionHas('success');

        $payment = SalesRetainerPayment::where('customer_id', $this->client->id)->firstOrFail();
        $this->assertSame(['40.00', $bank], [$payment->payment_amount, $payment->bank_account_id]);
    }

    public function test_two_waiting_payments_cannot_overpay_a_retainer(): void
    {
        $retainer = $this->retainer(['status' => 'accepted']);
        [$first, $second] = [$this->payment($retainer, 80), $this->payment($retainer, 80)];

        $this->as($this->company);
        $this->patch(route('retainer-payments.update-status', $first), ['status' => 'cleared'])->assertSessionHas('success');
        $this->patch(route('retainer-payments.update-status', $second), ['status' => 'cleared'])->assertSessionHas('error');
        $this->assertSame(['80.00', '20.00'], [$retainer->fresh()->paid_amount, $retainer->fresh()->balance_amount]);
        $this->assertFalse(JournalEntry::where('reference_type', 'retainer_payment')->where('reference_id', $second->id)->exists());
    }

    public function test_a_service_retainer_becomes_one_service_invoice(): void
    {
        $service  = ProductServiceItem::where('created_by', self::COMPANY)->where('type', 'service')->firstOrFail();
        $retainer = $this->retainer(['status' => 'accepted', 'due_date' => '2026-01-01']);
        (new SalesRetainerItem())->forceFill(['retainer_id' => $retainer->id, 'product_id' => $service->id, 'quantity' => 1, 'unit_price' => 100, 'total_amount' => 100])->save();

        $this->as($this->company);
        $this->patch(route('retainer-payments.update-status', $this->payment($retainer, 60)), ['status' => 'cleared'])->assertSessionHas('success');
        $late = $this->payment($retainer, 10);
        $this->post(route('retainers.convert-to-invoice', $retainer))->assertSessionHas('success');
        $this->post(route('retainers.convert-to-invoice', $retainer))->assertSessionHas('error');

        $invoice = SalesInvoice::where('customer_id', $this->client->id)->sole();
        $this->assertSame(['service', 'partial', '60.00', '40.00'], [$invoice->type, $invoice->status, $invoice->paid_amount, $invoice->balance_amount]);
        $this->assertSame(1, JournalEntry::where('reference_type', 'service_invoice')->where('reference_id', $invoice->id)->count());
        $this->assertSame(1, JournalEntry::where('reference_type', 'retainer_to_invoice')->where('reference_id', $retainer->id)->count());

        // A payment that was still waiting cannot change the invoiced retainer.
        $this->patch(route('retainer-payments.update-status', $late), ['status' => 'cleared'])->assertSessionHas('error');
        $this->assertSame('converted', $retainer->fresh()->status);
    }
}
