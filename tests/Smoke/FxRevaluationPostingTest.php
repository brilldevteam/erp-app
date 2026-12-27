<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\FxRevaluation;
use Workdo\DoubleEntry\Services\FxRevaluationPosting;

/**
 * Finance phase 2 D3a (PROVISIONAL): month-end FX revaluation posting. Checks: one control line per document with its
 * contact, gain and loss lines; reversal on day 1 next month; write-offs and payments dated by the month end; a
 * mismatched document never posted; rate-1 posted only when reviewed; missing rate stops the run; month end only;
 * double post refused; closed month refused; cancel posts a compensating pair; switch, permission and isolation.
 *
 * Company 4 has no foreign-currency documents of its own, so only the fixtures enter the run.
 */
class FxRevaluationPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER = 664;
    private const END = '2031-01-31';
    private const CUSTOMER = 105;
    private const VENDOR = 119;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->login(User::findOrFail(self::COMPANY));
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function setUpCompany(bool $posting = true): void
    {
        setSetting(FxRevaluation::ENABLED, 'on', self::COMPANY);
        setSetting(FxRevaluation::GAIN_ACCOUNT, (string) $this->account('4300'), self::COMPANY);
        setSetting(FxRevaluation::LOSS_ACCOUNT, (string) $this->account('5001'), self::COMPANY);
        setSetting(FxRevaluationPosting::ENABLED, $posting ? 'on' : 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        DB::table('fx_revaluation_rates')->insert(['rate_date' => self::END, 'currency_code' => 'EUR', 'rate' => 4.05, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function document(string $table, float $total, float $rate, string $date = '2031-01-10', string $currency = 'EUR'): array
    {
        $sales = $table === 'sales_invoices';
        $id = DB::table($table)->insertGetId([
            'invoice_number' => 'QA-FXP-'.uniqid(), 'invoice_date' => $date, 'due_date' => $date, $sales ? 'customer_id' : 'vendor_id' => $sales ? self::CUSTOMER : self::VENDOR,
            'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => 0, 'balance_amount' => $total,
            'status' => 'posted', 'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => $rate,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'table' => $table];
    }

    private function pay(array $document, float $amount, string $date): void
    {
        [$payments, $allocations, $party, $partyId] = $document['table'] === 'sales_invoices'
            ? ['customer_payments', 'customer_payment_allocations', 'customer_id', self::CUSTOMER] : ['vendor_payments', 'vendor_payment_allocations', 'vendor_id', self::VENDOR];
        $payment = DB::table($payments)->insertGetId(['payment_number' => 'QA-FXPP-'.uniqid(), 'payment_date' => $date, $party => $partyId, 'bank_account_id' => 1,
            'payment_amount' => $amount, 'status' => 'cleared', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($allocations)->insert(['payment_id' => $payment, 'invoice_id' => $document['id'], 'allocated_amount' => $amount, 'created_at' => now(), 'updated_at' => now()]);
        DB::table($document['table'])->where('id', $document['id'])->update(['paid_amount' => DB::raw("paid_amount + {$amount}"), 'balance_amount' => DB::raw("balance_amount - {$amount}")]);
    }

    /** @return array<int, array{account:int, contact:?int, debit:float, credit:float}> */
    private function lines(int $journalId): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->orderBy('id')->get()
            ->map(fn ($l) => ['account' => (int) $l->account_id, 'contact' => $l->contact_id ? (int) $l->contact_id : null, 'debit' => round((float) $l->debit_amount, 2), 'credit' => round((float) $l->credit_amount, 2)])->all();
    }

    private function runFor(string $date = self::END): ?object
    {
        return DB::table('fx_revaluation_runs')->where('company_id', self::COMPANY)->where('revaluation_date', $date)->where('active', true)->first();
    }

    public function test_posts_one_line_per_document_with_gain_loss_and_reversal_on_day_one(): void
    {
        $this->setUpCompany();
        $invoice = $this->document('sales_invoices', 1000, 4.00);          // receivable worth more: gain 50.00
        $this->pay($invoice, 200, '2031-01-20');                             // open 800 on the month end: gain 40.00
        $this->pay($invoice, 100, '2031-02-05');                             // after the month end: ignored
        $bill = $this->document('purchase_invoices', 500, 4.00);             // payable worth more: loss 25.00

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $run = $this->runFor();
        $this->assertNotNull($run);
        $this->assertSame('2031-02-01', $run->reversal_date);
        $this->assertEquals(40.00, (float) $run->gain);
        $this->assertEquals(25.00, (float) $run->loss);

        $journal = $this->lines($run->journal_id);
        $this->assertEquals([
            ['account' => $this->account('1100'), 'contact' => self::CUSTOMER, 'debit' => 40.0, 'credit' => 0.0],
            ['account' => $this->account('2000'), 'contact' => self::VENDOR, 'debit' => 0.0, 'credit' => 25.0],
            ['account' => $this->account('4300'), 'contact' => null, 'debit' => 0.0, 'credit' => 40.0],
            ['account' => $this->account('5001'), 'contact' => null, 'debit' => 25.0, 'credit' => 0.0],
        ], $journal);
        $reversal = DB::table('journal_entries')->find($run->reversal_journal_id);
        $this->assertSame('2031-02-01', substr((string) $reversal->journal_date, 0, 10));
        $this->assertEquals($run->journal_id, $reversal->reversal_of_id);
        $this->assertEquals(array_map(fn ($l) => ['debit' => $l['credit'], 'credit' => $l['debit']] + $l, $journal), $this->lines($run->reversal_journal_id));
        // Source documents are never changed.
        $this->assertEquals(4.00, (float) DB::table('sales_invoices')->where('id', $invoice['id'])->value('exchange_rate'));
        $this->assertEquals(700.00, (float) DB::table('sales_invoices')->where('id', $invoice['id'])->value('balance_amount'));
    }

    public function test_write_off_dated_by_the_month_end_reduces_the_open_amount(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('invoice_write_offs')) {
            $this->markTestSkipped('invoice_write_offs not migrated');
        }
        $this->setUpCompany();
        $invoice = $this->document('sales_invoices', 1000, 4.00);
        DB::table('invoice_write_offs')->insert(['company_id' => self::COMPANY, 'sales_invoice_id' => $invoice['id'], 'write_off_date' => '2031-01-25', 'amount' => 400, 'base_amount' => 1600,
            'reason' => 'QA', 'status' => 'posted', 'request_token' => uniqid(), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sales_invoices')->where('id', $invoice['id'])->update(['written_off_amount' => 400, 'balance_amount' => 600, 'status' => 'partial']);

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $this->assertEquals(30.00, (float) $this->runFor()->gain);   // 600 x (4.05 - 4.00)
    }

    public function test_mismatched_document_is_never_posted_and_rate_one_needs_a_review(): void
    {
        $this->setUpCompany();
        $good = $this->document('sales_invoices', 100, 4.00);                                 // gain 5.00
        $mismatch = $this->document('sales_invoices', 1000, 4.00);
        DB::table('sales_invoices')->where('id', $mismatch['id'])->update(['balance_amount' => 300]);   // no payment explains it
        $rateOne = $this->document('purchase_invoices', 100, 1.00);                           // would be a loss of 305.00

        // A review of the mismatched document does not let it in; the rate-1 document stays out until reviewed.
        foreach ([[$mismatch, 'sales_invoice']] as [$doc, $type]) {
            $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => $type, 'document_id' => $doc['id'], 'reason' => 'QA checked'])->assertSessionHasNoErrors();
        }
        $snapshot = app(FxRevaluationPosting::class)->snapshot(self::COMPANY, self::END);
        $this->assertSame([$good['id']], array_column($snapshot['documents'], 'id'));
        $this->assertEqualsCanonicalizing([$mismatch['id'], $rateOne['id']], array_column($snapshot['left_out'], 'id'));

        $this->post(route('double-entry.fx-revaluation.reviews.store'), ['document_type' => 'purchase_invoice', 'document_id' => $rateOne['id'], 'reason' => 'QA rate checked'])->assertSessionHasNoErrors();
        $snapshot = app(FxRevaluationPosting::class)->snapshot(self::COMPANY, self::END);
        $this->assertEqualsCanonicalizing([$good['id'], $rateOne['id']], array_column($snapshot['documents'], 'id'));
        $this->assertEquals(305.00, $snapshot['loss']);
    }

    public function test_missing_rate_month_end_duplicate_and_closed_month_are_refused(): void
    {
        $this->setUpCompany();
        $this->document('sales_invoices', 1000, 4.00);
        $usd = $this->document('sales_invoices', 50, 3.64, '2031-01-12', 'USD');
        $journals = DB::table('journal_entries')->where('created_by', self::COMPANY)->count();

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasErrors('revaluation_date');
        $this->assertNull($this->runFor());
        DB::table('sales_invoices')->where('id', $usd['id'])->delete();

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => '2031-01-30'])->assertSessionHasErrors('revaluation_date');

        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2026-01-01', 'closed_through' => self::END]);
        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHas('error');
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->assertSame($journals, DB::table('journal_entries')->where('created_by', self::COMPANY)->count());

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasErrors('revaluation_date');
        $this->assertSame(1, DB::table('fx_revaluation_runs')->where('company_id', self::COMPANY)->count());
        $this->assertSame($journals + 2, DB::table('journal_entries')->where('created_by', self::COMPANY)->count());
    }

    public function test_cancel_posts_a_compensating_pair_and_allows_a_new_run(): void
    {
        $this->setUpCompany();
        $this->document('sales_invoices', 1000, 4.00);
        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $run = $this->runFor();

        $this->post(route('double-entry.fx-revaluation.runs.cancel', $run->id), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->post(route('double-entry.fx-revaluation.runs.cancel', $run->id), ['cancel_reason' => 'Wrong rate'])->assertSessionHasNoErrors();
        $cancelled = DB::table('fx_revaluation_runs')->find($run->id);
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertNull($cancelled->active);
        $this->assertSame(self::END, substr((string) DB::table('journal_entries')->where('id', $cancelled->cancel_journal_id)->value('journal_date'), 0, 10));
        $this->assertSame('2031-02-01', substr((string) DB::table('journal_entries')->where('id', $cancelled->cancel_reversal_journal_id)->value('journal_date'), 0, 10));
        // All four journals net to zero on every account.
        $net = DB::table('journal_entry_items')->whereIn('journal_entry_id', [$run->journal_id, $run->reversal_journal_id, $cancelled->cancel_journal_id, $cancelled->cancel_reversal_journal_id])
            ->groupBy('account_id')->selectRaw('account_id, ROUND(SUM(debit_amount - credit_amount), 2) as net')->pluck('net')->map(fn ($n) => (float) $n)->unique()->values()->all();
        $this->assertSame([0.0], $net);
        $this->post(route('double-entry.fx-revaluation.runs.cancel', $run->id), ['cancel_reason' => 'again'])->assertSessionHasErrors('cancel_reason');

        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $this->assertNotNull($this->runFor());
    }

    public function test_switch_permission_and_company_isolation(): void
    {
        $this->setUpCompany(false);
        $this->document('sales_invoices', 1000, 4.00);
        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasErrors('revaluation_date');

        // The server lock refuses switching posting on.
        config(['provisional.finance' => false]);
        $this->put(route('double-entry.fx-revaluation.posting-switch'), ['enabled' => true])->assertStatus(403);
        config(['provisional.finance' => true]);
        $this->assertFalse(FxRevaluationPosting::enabled(self::COMPANY));

        setSetting(FxRevaluationPosting::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => self::END])->assertSessionHasNoErrors();
        $run = $this->runFor();

        // Another company cannot cancel it.
        $this->login(User::findOrFail(self::OTHER));
        $this->post(route('double-entry.fx-revaluation.runs.cancel', $run->id), ['cancel_reason' => 'x'])->assertNotFound();
        $this->assertSame('posted', DB::table('fx_revaluation_runs')->where('id', $run->id)->value('status'));

        // A staff user without the post right is refused.
        $staff = User::where('created_by', self::COMPANY)->where('type', 'staff')->first();
        if ($staff && !$staff->can(FxRevaluationPosting::POST_PERMISSION)) {
            $this->login($staff);
            $this->post(route('double-entry.fx-revaluation.runs.store'), ['revaluation_date' => '2031-02-28'])->assertForbidden();
            $this->post(route('double-entry.fx-revaluation.runs.cancel', $run->id), ['cancel_reason' => 'x'])->assertForbidden();
        }
    }
}
