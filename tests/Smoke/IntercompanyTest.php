<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalReversal;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupReporting;

/**
 * Finance phase 2 E2a (PROVISIONAL, Shakir #9): intercompany marks, balances and confirmed document links.
 * See docs/plans/finance-phase-2-postings-plan.md section 14.8. Nothing here posts a journal or writes another company's books.
 */
class IntercompanyTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 664;      // Brill, QAR
    private const SISTER = 4;      // QAR
    private const USD = 148;       // NABCO, USD
    private const HOME_CUSTOMER = 665;
    private const SISTER_VENDOR = 119;
    private const PERIOD = ['from_date' => '2031-01-01', 'to_date' => '2031-12-31'];

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::SISTER, self::USD] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(int $user): void
    {
        $user = User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(int $company): void
    {
        setSetting(GroupReporting::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function grant(int $grantor, int $grantee): void
    {
        $this->login($grantor);
        $this->switchOn($grantor);
        $u = User::findOrFail($grantee);
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => $u->email, 'company_name' => $u->name])->assertSessionHasNoErrors();
    }

    /** Sister grants home; home selects sister. Returns logged in as home. */
    private function group(): void
    {
        $this->grant(self::SISTER, self::HOME);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
    }

    private function tag(string $side, int $user, ?int $company): \Illuminate\Testing\TestResponse
    {
        return $this->put(route('double-entry.group-reporting.contacts'), ['side' => $side, 'user_id' => $user, 'group_company_id' => $company]);
    }

    private function invoice(int $company, int $customer, float $total, string $status = 'posted', string $currency = 'QAR'): SalesInvoice
    {
        return SalesInvoice::create(['invoice_number' => 'IC-'.uniqid(), 'invoice_date' => '2031-03-01', 'due_date' => '2031-03-31', 'customer_id' => $customer,
            'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => 0, 'balance_amount' => $total,
            'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'status' => $status, 'type' => 'product',
            'creator_id' => $company, 'created_by' => $company]);
    }

    private function bill(int $company, int $vendor, float $total, ?string $reference = null, string $currency = 'QAR'): PurchaseInvoice
    {
        return PurchaseInvoice::create(['invoice_number' => 'ICB-'.uniqid(), 'invoice_date' => '2031-03-02', 'due_date' => '2031-04-01', 'vendor_id' => $vendor,
            'supplier_invoice_number' => $reference, 'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total,
            'paid_amount' => 0, 'balance_amount' => $total, 'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'status' => 'posted', 'creator_id' => $company, 'created_by' => $company]);
    }

    private function account(int $company, string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'intercompany-balances'] + self::PERIOD))->assertOk()->json();
    }

    private function row(array $report, string $start): ?array
    {
        return collect($report['rows'])->first(fn ($r) => str_starts_with((string) ($r['item'] ?? ''), $start));
    }

    public function test_writes_refused_while_group_reporting_is_off(): void
    {
        $this->login(self::HOME);
        $this->tag('customer', self::HOME_CUSTOMER, self::SISTER)->assertSessionHasErrors('enabled');
        $this->put(route('double-entry.group-reporting.intercompany-accounts'), ['account_id' => $this->account(self::HOME, '1300'), 'flag' => true])->assertSessionHasErrors('enabled');
        $this->get(route('double-entry.group-reporting.intercompany', self::SISTER))->assertSessionHasErrors('enabled');
        $this->assertSame(0, (int) DB::table('customers')->where('user_id', self::HOME_CUSTOMER)->where('created_by', self::HOME)->value('group_company_id'));
        $this->assertSame([], $this->report()['rows']);
    }

    public function test_marks_need_a_grant_either_way_and_posted_documents_keep_their_mark(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->tag('customer', self::HOME_CUSTOMER, self::SISTER)->assertSessionHasErrors('group_company_id');   // no grant yet

        // Home grants sister (home -> member): enough to mark, not enough to read sister.
        $u = User::findOrFail(self::SISTER);
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => $u->email, 'company_name' => $u->name])->assertSessionHasNoErrors();
        $this->tag('customer', self::HOME_CUSTOMER, self::SISTER)->assertSessionHasNoErrors();
        $this->get(route('double-entry.group-reporting.intercompany', self::SISTER))->assertNotFound();

        $draft = $this->invoice(self::HOME, self::HOME_CUSTOMER, 100, 'draft');
        $posted = $this->invoice(self::HOME, self::HOME_CUSTOMER, 200);
        $this->assertNull($draft->fresh()->counterparty_company_id, 'drafts carry no mark');
        $this->assertSame(self::SISTER, (int) $posted->fresh()->counterparty_company_id);

        $this->tag('customer', self::HOME_CUSTOMER, null)->assertSessionHasNoErrors();
        $this->assertSame(self::SISTER, (int) $posted->fresh()->counterparty_company_id, 'retagging does not move posted history');
        $draft->update(['status' => 'posted']);
        $this->assertNull($draft->fresh()->counterparty_company_id, 'a draft posted after the mark was cleared carries none');

        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::HOME)->where('document_type', 'group_contact')->exists() ||
            DB::table('audit_logs')->where('company_id', self::HOME)->where('document_number', 'like', '%group company%')->exists(), 'tag audited');
    }

    public function test_account_flag_rules(): void
    {
        $this->group();
        $flag = fn (string $code, bool $value) => $this->put(route('double-entry.group-reporting.intercompany-accounts'), ['account_id' => $this->account(self::HOME, $code), 'flag' => $value]);
        $flag('4100', true)->assertSessionHasErrors('account_id');    // P&L account
        $flag('1100', true)->assertSessionHasErrors('account_id');    // receivable control
        $flag('2000', true)->assertSessionHasErrors('account_id');    // payable control
        $flag('1300', true)->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('chart_of_accounts')->where('id', $this->account(self::HOME, '1300'))->value('is_intercompany'));
        $this->assertSame(0, (int) DB::table('chart_of_accounts')->where('created_by', self::SISTER)->where('is_intercompany', 1)->where('account_code', '1300')->count(), 'other company untouched');
    }

    public function test_manual_journal_line_counterparty_validation_reversal_and_audit(): void
    {
        $this->group();
        $this->put(route('double-entry.group-reporting.intercompany-accounts'), ['account_id' => $this->account(self::HOME, '1300'), 'flag' => true])->assertSessionHasNoErrors();
        $payload = fn (string $code, ?int $company) => ['journal_date' => '2031-03-05', 'description' => 'E2a intercompany test', 'items' => [
            ['account_id' => $this->account(self::HOME, $code), 'debit_amount' => 50, 'credit_amount' => 0, 'counterparty_company_id' => $company],
            ['account_id' => $this->account(self::HOME, '1010'), 'debit_amount' => 0, 'credit_amount' => 50],
        ]];
        $this->post(route('double-entry.manual-journal-entries.store'), $payload('1020', self::SISTER))->assertSessionHasErrors();   // account not flagged
        $this->post(route('double-entry.manual-journal-entries.store'), $payload('1300', 5928))->assertSessionHasErrors();          // no grant with that company
        $this->post(route('double-entry.manual-journal-entries.store'), $payload('1300', self::SISTER))->assertSessionHasNoErrors();

        $entry = JournalEntry::where('created_by', self::HOME)->where('description', 'E2a intercompany test')->latest('id')->firstOrFail();
        $line = $entry->items()->where('debit_amount', 50)->firstOrFail();
        $this->assertSame(self::SISTER, (int) $line->counterparty_company_id);
        $this->assertNull($entry->items()->where('credit_amount', 50)->value('counterparty_company_id'));

        $entry->update(['status' => 'posted']);
        $reversal = DB::transaction(fn () => app(JournalReversal::class)->reverse($entry->fresh(), ['reference_type' => 'manual', 'reference_id' => $entry->id, 'description' => 'E2a test']));
        $this->assertSame(self::SISTER, (int) DB::table('journal_entry_items')->where('journal_entry_id', $reversal->id)->where('credit_amount', 50)->value('counterparty_company_id'));
    }

    public function test_balances_report_and_confirmed_links(): void
    {
        $this->group();
        $this->tag('customer', self::HOME_CUSTOMER, self::SISTER)->assertSessionHasNoErrors();
        $ours = $this->invoice(self::HOME, self::HOME_CUSTOMER, 300);
        $other = $this->invoice(self::HOME, self::HOME_CUSTOMER, 40);

        $this->login(self::SISTER);
        $this->tag('vendor', self::SISTER_VENDOR, self::HOME)->assertSessionHasNoErrors();
        $theirs = $this->bill(self::SISTER, self::SISTER_VENDOR, 290, $ours->invoice_number);
        $usdBill = $this->bill(self::SISTER, self::SISTER_VENDOR, 10, null, 'USD');

        $this->login(self::HOME);
        $report = $this->report();
        $row = $this->row($report, 'We sell to them');
        $this->assertEquals(340.0, $row['home']);
        $this->assertEquals(300.0, $row['member']);      // 290 + 10 (the USD bill at rate 1)
        $this->assertEquals(40.0, $row['difference']);
        $this->assertStringContainsString('current open balance', strtolower(json_encode($report['notes'])));

        $page = $this->get(route('double-entry.group-reporting.intercompany', self::SISTER))->assertOk();
        $props = $page->viewData('page')['props'];
        $this->assertCount(1, $props['candidates'], 'reference match offered as a candidate');

        $link = fn ($homeType, $homeId, $memberType, $memberId) => $this->post(route('double-entry.group-reporting.intercompany.links', self::SISTER),
            ['home_type' => $homeType, 'home_id' => $homeId, 'member_type' => $memberType, 'member_id' => $memberId]);
        $link('sales_invoice', $ours->id, 'sales_invoice', $theirs->id)->assertSessionHasErrors('link');      // wrong pair
        $link('sales_invoice', $ours->id, 'purchase_invoice', $usdBill->id)->assertSessionHasErrors('link');  // different currency
        $link('sales_invoice', $ours->id, 'purchase_invoice', $theirs->id)->assertSessionHasNoErrors();
        $link('sales_invoice', $other->id, 'purchase_invoice', $theirs->id)->assertSessionHasErrors('link');  // their bill already linked
        $saved = DB::table('intercompany_document_links')->where('created_by', self::HOME)->where('home_id', $ours->id)->first();
        $this->assertEquals([300.0, 290.0], [(float) $saved->home_amount, (float) $saved->member_amount]);

        $this->post(route('double-entry.group-reporting.intercompany.links.cancel', [self::SISTER, $saved->id]), ['reason' => ''])->assertSessionHasErrors();
        $this->post(route('double-entry.group-reporting.intercompany.links.cancel', [self::SISTER, $saved->id]), ['reason' => 'Wrong pair'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', DB::table('intercompany_document_links')->where('id', $saved->id)->value('status'));
        $link('sales_invoice', $other->id, 'purchase_invoice', $theirs->id)->assertSessionHasNoErrors();      // free again after cancel
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::HOME)->where('document_type', 'intercompany_link')->exists());
    }

    public function test_revoke_hides_the_member_everywhere_and_nothing_is_posted(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()];
        $this->group();
        $this->tag('customer', self::HOME_CUSTOMER, self::SISTER)->assertSessionHasNoErrors();
        $ours = $this->invoice(self::HOME, self::HOME_CUSTOMER, 300);
        $this->login(self::SISTER);
        $this->tag('vendor', self::SISTER_VENDOR, self::HOME)->assertSessionHasNoErrors();
        $theirs = $this->bill(self::SISTER, self::SISTER_VENDOR, 300);

        $grant = GroupReportingGrant::where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->firstOrFail();
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertRedirect();

        $this->login(self::HOME);
        $this->assertNull($this->row($this->report(), 'We sell to them'));
        $this->get(route('double-entry.group-reporting.intercompany', self::SISTER))->assertNotFound();
        $this->post(route('double-entry.group-reporting.intercompany.links', self::SISTER),
            ['home_type' => 'sales_invoice', 'home_id' => $ours->id, 'member_type' => 'purchase_invoice', 'member_id' => $theirs->id])->assertNotFound();
        $this->get(route('double-entry.group-reporting.index'))->assertOk();
        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()], 'nothing is posted');
    }
}
