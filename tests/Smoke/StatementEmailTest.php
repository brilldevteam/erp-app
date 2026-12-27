<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Workdo\Account\Jobs\SendCustomerStatementEmail;
use Workdo\Account\Mail\CustomerStatementMail;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\StatementEmailLog;
use Workdo\Account\Services\StatementEmail;

/** Finance phase 2, item 22: customer statement email, off by default and behind the provisional server lock. */
class StatementEmailTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    private function company(): User
    {
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);

        return $company;
    }

    private function customer(User $company, ?string $email): Customer
    {
        $user = User::create(['name' => 'P2 Mail Customer', 'email' => 'p2m-' . uniqid() . '@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'client', 'created_by' => $company->id, 'creator_id' => $company->id]);
        $id = DB::table('customers')->insertGetId(['user_id' => $user->id, 'customer_code' => 'P2M-' . uniqid(), 'company_name' => 'P2 Mail Customer',
            'contact_person_name' => 'P2', 'contact_person_email' => $email, 'creator_id' => $company->id, 'created_by' => $company->id,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('sales_invoices')->insert(['invoice_number' => 'P2MI-' . uniqid(), 'invoice_date' => '2031-01-05', 'due_date' => '2031-02-05',
            'customer_id' => $user->id, 'subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'paid_amount' => 0,
            'balance_amount' => 100, 'status' => 'posted', 'type' => 'product', 'creator_id' => $company->id, 'created_by' => $company->id,
            'created_at' => now(), 'updated_at' => now()]);

        return Customer::findOrFail($id);
    }

    private function send(Customer $customer)
    {
        return $this->post(route('account.customers.workspace.statement-email', $customer->id), ['start_date' => '2031-01-01', 'end_date' => '2031-01-31']);
    }

    public function test_locked_server_refuses_switch_and_send(): void
    {
        config(['provisional.finance' => false, 'provisional.email' => false]);
        Bus::fake();
        $company = $this->company();
        $customer = $this->customer($company, 'p2-statement@example.test');
        setSetting(StatementEmail::ENABLED, 'on', $company->id);   // a setting written straight into the database does nothing

        $this->put(route('account.customers.statement-email-switch'), ['enabled' => true])->assertSessionHas('error');
        $this->send($customer)->assertSessionHas('error');
        $this->assertSame(0, StatementEmailLog::where('customer_id', $customer->user_id)->count());
        Bus::assertNothingDispatched();
        $this->put(route('account.customers.statement-email-switch'), ['enabled' => false])->assertSessionHas('success');
    }

    public function test_requested_then_sent_after_the_response_once_with_attachment(): void
    {
        config(['provisional.email' => true]);
        Bus::fake();
        Mail::fake();
        $company = $this->company();
        $customer = $this->customer($company, 'p2-statement@example.test');

        $this->send($customer)->assertSessionHas('error');   // switch still off
        $this->put(route('account.customers.statement-email-switch'), ['enabled' => true])->assertSessionHas('success');
        $this->send($customer)->assertSessionHas('success');
        $this->send($customer)->assertSessionHas('error');   // second click: already handled

        $log = StatementEmailLog::where('customer_id', $customer->user_id)->sole();
        $this->assertSame(['sent', 'p2-statement@example.test', '2031-01-01', 1], [$log->status, $log->recipient, $log->start_date->toDateString(), (int) $log->attempts]);
        Bus::assertNothingDispatched();                       // no queue: sent after the response
        $this->assertDatabaseHas('audit_logs', ['company_id' => self::COMPANY, 'document_type' => 'statement_email', 'action' => 'email_requested']);
        $this->assertDatabaseHas('customer_activity_logs', ['subject_id' => $log->id, 'event_type' => 'statement.email_requested']);
        Mail::assertSent(CustomerStatementMail::class, fn ($mail) => $mail->hasTo('p2-statement@example.test')
            && str_contains($mail->template->content, 'Closing balance') && str_contains($mail->template->content, '100.00')
            && $mail->build() && count($mail->rawAttachments) === 1 && str_ends_with($mail->rawAttachments[0]['name'], '.xlsx')
            && str_starts_with($mail->rawAttachments[0]['data'], 'PK'));
        Mail::assertSentCount(1);

        // The old job, run by a worker for the same row, sends nothing more.
        (new SendCustomerStatementEmail($log->id))->handle(app(\Workdo\Account\Services\StatementEmailSender::class));
        Mail::assertSentCount(1);

        // Switched off after the request: the sender skips it instead of sending.
        $other = $this->customer($company, 'p2-other@example.test');
        $row = StatementEmailLog::create(['created_by' => $company->id, 'customer_id' => $other->user_id, 'sent_by' => $company->id, 'recipient' => 'p2-other@example.test', 'status' => 'requested']);
        $this->put(route('account.customers.statement-email-switch'), ['enabled' => false]);
        app(\Workdo\Account\Services\StatementEmailSender::class)->send($row->id);
        $this->assertSame('skipped', $row->fresh()->status);
        Mail::assertSentCount(1);
    }

    public function test_no_email_other_company_and_permission(): void
    {
        config(['provisional.finance' => true, 'provisional.email' => true]);
        Bus::fake();
        $company = $this->company();
        setSetting(StatementEmail::ENABLED, 'on', $company->id);
        $this->send($this->customer($company, 'not-an-email'))->assertSessionHas('error', 'This customer has no valid contact email.');

        $foreign = Customer::where('created_by', '!=', $company->id)->first();
        if ($foreign) {
            $this->send($foreign)->assertNotFound();
        }

        $customer = $this->customer($company, 'p2-statement@example.test');
        $staffId = DB::table('users')->insertGetId(['name' => 'P2 Mail Staff', 'email' => 'p2ms-' . uniqid() . '@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => $company->id, 'created_by' => $company->id, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $staff->givePermissionTo(['manage-customers', 'manage-any-customers']);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
        $this->send($customer)->assertForbidden();                                              // no statement report right
        $this->put(route('account.customers.statement-email-switch'), ['enabled' => false])->assertForbidden();   // owner only
        Bus::assertNothingDispatched();
    }
}
