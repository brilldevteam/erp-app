<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\SalesInvoice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\CostCentres;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\JournalService;

class CostCentrePostingTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
    }

    private function centre(string $code, int $company = 4): CostCentre
    {
        return CostCentre::forceCreate([
            'code' => $code, 'name' => $code, 'is_active' => true,
            'creator_id' => $company, 'created_by' => $company,
        ]);
    }

    public function test_service_debit_note_reverses_expense_in_its_cost_centre(): void
    {
        $centre = $this->centre('CC-DEBIT-NOTE');
        $expense = ChartOfAccount::billAccountOptions(4)->first(fn ($account) => CostCentres::carries($account));
        $vendor = \App\Models\User::where('created_by', 4)->where('type', 'vendor')->value('id');
        $this->assertNotNull($expense);
        $this->assertNotNull($vendor);

        $note = DebitNote::forceCreate([
            'debit_note_number' => 'DN-TEST-'.uniqid(), 'debit_note_date' => now()->toDateString(),
            'vendor_id' => $vendor, 'cost_centre_id' => $centre->id, 'reason' => 'Service credit',
            'status' => 'draft', 'subtotal' => 5, 'discount_amount' => 0, 'tax_amount' => 0,
            'total_amount' => 5, 'balance_amount' => 5, 'exchange_rate' => 1,
            'creator_id' => 4, 'created_by' => 4,
        ]);
        $note->items()->create([
            'account_id' => $expense->id, 'quantity' => 1, 'unit_price' => 5,
            'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 5,
            'creator_id' => 4, 'created_by' => 4,
        ]);

        $journal = app(JournalService::class)->createDebitNoteJournal($note);
        $this->assertEquals(5, (float) $journal->items()->where('account_id', $expense->id)
            ->where('cost_centre_id', $centre->id)->sum('credit_amount'));
        $this->assertEquals(0, (float) $journal->items()->where('account_id', $expense->id)->sum('debit_amount'));
        $this->assertEquals(5, (float) $journal->items()->whereHas('account', fn ($query) => $query->where('account_code', '2000'))
            ->whereNull('cost_centre_id')->sum('debit_amount'));
    }

    public function test_centres_are_company_scoped_and_inactive_centres_are_only_kept_on_the_same_record(): void
    {
        $own = $this->centre('CC-OWN');
        $foreign = $this->centre('CC-FOREIGN', 664);

        $this->assertSame($own->id, CostCentres::resolve($own->id));
        $this->assertNotContains($foreign->id, array_column(CostCentres::options(), 'id'));
        try {
            CostCentres::resolve($foreign->id);
            $this->fail('A foreign centre was accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $own->update(['is_active' => false]);
        $this->assertSame($own->id, CostCentres::resolve($own->id, $own->id));
        try {
            CostCentres::resolve($own->id);
            $this->fail('An inactive centre was accepted on a new record.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
    }

    public function test_a_bill_posts_two_expense_lines_separately_and_leaves_payables_untagged(): void
    {
        $first = $this->centre('CC-FIRST');
        $second = $this->centre('CC-SECOND');
        $expense = ChartOfAccount::billAccountOptions(4)->first(fn ($account) => CostCentres::carries($account));
        $this->assertNotNull($expense);
        $vendor = \App\Models\User::where('created_by', 4)->where('type', 'vendor')->value('id');
        $this->assertNotNull($vendor);

        $bill = PurchaseInvoice::forceCreate([
            'invoice_number' => 'CC-BILL-'.uniqid(), 'invoice_date' => now()->toDateString(),
            'due_date' => now()->addWeek()->toDateString(), 'vendor_id' => $vendor,
            'subtotal' => 35, 'discount_amount' => 0, 'tax_amount' => 0,
            'total_amount' => 35, 'balance_amount' => 35, 'status' => 'draft',
            'cost_centre_id' => $first->id,
            'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(4),
            'exchange_rate' => 1, 'creator_id' => 4, 'created_by' => 4,
        ]);
        foreach ([[$first->id, 10], [$second->id, 20], [null, 5]] as [$centreId, $amount]) {
            PurchaseInvoiceItem::create([
                'invoice_id' => $bill->id, 'item_name' => 'Service', 'account_id' => $expense->id,
                'cost_centre_id' => $centreId, 'quantity' => 1, 'unit_price' => $amount,
            ]);
        }

        $journal = app(JournalService::class)->createPurchaseInventoryJournal($bill);
        $debits = $journal->items()->where('account_id', $expense->id)->pluck('debit_amount', 'cost_centre_id');
        $this->assertEquals(10, (float) $debits[$first->id]);
        $this->assertEquals(20, (float) $debits[$second->id]);
        $this->assertEquals(5, (float) $journal->items()->where('account_id', $expense->id)->whereNull('cost_centre_id')->sum('debit_amount'));
        $this->assertEquals(35, (float) $journal->items()->whereNull('cost_centre_id')->sum('credit_amount'));
        $this->assertTrue($first->isUsed());
    }

    public function test_bill_form_defaults_missing_line_centre_but_preserves_explicit_unassigned(): void
    {
        $this->checkFailure = false;
        $centre = $this->centre('CC-DEFAULT');
        $expense = ChartOfAccount::billAccountOptions(4)->first(fn ($account) => CostCentres::carries($account));
        $this->assertNotNull($expense);
        $vendor = \App\Models\User::where('created_by', 4)->where('type', 'vendor')->value('id');
        $this->assertNotNull($vendor);
        $this->post(route('purchase-invoices.store'), [
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'vendor_id' => $vendor, 'cost_centre_id' => $centre->id,
            'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(4),
            'exchange_rate' => 1,
            'items' => [
                ['item_name' => 'Defaulted line', 'account_id' => $expense->id, 'quantity' => 1, 'unit_price' => 10],
                ['item_name' => 'Unassigned line', 'account_id' => $expense->id, 'cost_centre_id' => null, 'quantity' => 1, 'unit_price' => 5],
            ],
        ])->assertSessionHasNoErrors();

        $bill = PurchaseInvoice::where('created_by', 4)->latest('id')->firstOrFail();
        $this->assertSame($centre->id, $bill->items()->where('item_name', 'Defaulted line')->firstOrFail()->cost_centre_id);
        $this->assertNull($bill->items()->where('item_name', 'Unassigned line')->firstOrFail()->cost_centre_id);
    }

    public function test_a_reversal_copies_cost_centres_only_to_the_lines_that_had_them(): void
    {
        $centre = $this->centre('CC-REV');
        $expense = ChartOfAccount::where('created_by', 4)->where('account_code', '5100')->firstOrFail();
        $bank = ChartOfAccount::where('created_by', 4)->where('account_code', '1000')->firstOrFail();
        $journal = JournalEntry::create([
            'journal_date' => now()->toDateString(), 'entry_type' => 'manual', 'reference_type' => 'Manual Journal',
            'description' => 'Cost centre reversal test', 'total_debit' => 5, 'total_credit' => 5,
            'status' => 'posted', 'creator_id' => 4, 'created_by' => 4,
        ]);
        foreach ([[$expense->id, $centre->id, 5, 0], [$bank->id, null, 0, 5]] as [$account, $centreId, $debit, $credit]) {
            JournalEntryItem::create([
                'journal_entry_id' => $journal->id, 'account_id' => $account, 'cost_centre_id' => $centreId,
                'description' => 'Cost centre test line',
                'debit_amount' => $debit, 'credit_amount' => $credit, 'creator_id' => 4, 'created_by' => 4,
            ]);
        }

        $reversal = app(JournalReversal::class)->reverse($journal, [
            'reference_type' => 'manual_reversal', 'reference_id' => $journal->id, 'description' => 'Reversal',
        ]);
        $this->assertEquals(5, (float) $reversal->items()->where('cost_centre_id', $centre->id)->sum('credit_amount'));
        $this->assertEquals(5, (float) $reversal->items()->whereNull('cost_centre_id')->sum('debit_amount'));
    }

    public function test_the_expense_form_rejects_a_foreign_centre_and_posts_an_own_centre(): void
    {
        $this->checkFailure = false;
        $own = $this->centre('CC-EXPENSE');
        $foreign = $this->centre('CC-NOT-OURS', 664);
        $payload = [
            'expense_date' => now()->toDateString(),
            'category_id' => DB::table('expense_categories')->where('created_by', 4)->value('id'),
            'bank_account_id' => DB::table('bank_accounts')->where('created_by', 4)->whereNotNull('gl_account_id')->value('id'),
            'chart_of_account_id' => ChartOfAccount::where('created_by', 4)->where('account_code', '5200')->value('id'),
            'amount' => 10, 'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(4),
            'exchange_rate' => 1, 'description' => 'Cost centre smoke test', 'reference_number' => null,
        ];

        $this->post(route('account.expenses.store'), $payload + ['cost_centre_id' => $foreign->id])
            ->assertSessionHasErrors('cost_centre_id');
        $this->post(route('account.expenses.store'), $payload + ['cost_centre_id' => $own->id])
            ->assertSessionHasNoErrors();
        $expense = Expense::where('created_by', 4)->latest('id')->firstOrFail();
        $this->assertSame($own->id, $expense->cost_centre_id);
        $this->post(route('account.expenses.approve', $expense))->assertSessionHasNoErrors();
        $this->post(route('account.expenses.post', $expense))->assertSessionHasNoErrors();
        $journal = JournalEntry::where('created_by', 4)->where('reference_type', 'expense')->where('reference_id', $expense->id)->latest('id')->firstOrFail();
        $this->assertEquals(10, (float) $journal->items()->where('cost_centre_id', $own->id)->sum('debit_amount'));
        $this->assertEquals(10, (float) $journal->items()->whereNull('cost_centre_id')->sum('credit_amount'));
    }

    public function test_a_service_invoice_form_rejects_a_foreign_centre_and_tags_revenue_when_posted(): void
    {
        $this->checkFailure = false;
        $own = $this->centre('CC-SALES');
        $foreign = $this->centre('CC-SALES-OTHER', 664);
        $payload = [
            'customer_id' => DB::table('sales_invoices')->where('created_by', 4)->value('customer_id'),
            'type' => 'service', 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(4),
            'exchange_rate' => 1,
            'items' => [['item_name' => 'Cost centre service', 'quantity' => 1, 'unit_price' => 25]],
        ];
        $this->post(route('sales-invoices.store'), $payload + ['cost_centre_id' => $foreign->id])
            ->assertSessionHasErrors('cost_centre_id');
        $this->post(route('sales-invoices.store'), $payload + ['cost_centre_id' => $own->id])
            ->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', 4)->latest('id')->firstOrFail();
        $this->assertSame($own->id, $invoice->cost_centre_id);
        $this->post(route('sales-invoices.post', $invoice))->assertSessionHasNoErrors();
        $journal = JournalEntry::where('created_by', 4)->where('reference_type', 'service_invoice')->where('reference_id', $invoice->id)->firstOrFail();
        $this->assertEquals(25, (float) $journal->items()->where('cost_centre_id', $own->id)->sum('credit_amount'));
        $this->assertEquals(25, (float) $journal->items()->whereNull('cost_centre_id')->sum('debit_amount'));
    }
}
