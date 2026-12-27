<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\JournalEntry;

/**
 * Release blocker B2: which account a debit note credits on approval, and the repair of drafts saved without one.
 * Stock product lines without a usable purchase account credit Inventory 1200 (same rule as bills). Service lines and
 * lines whose product no longer exists are never guessed: approval is refused until the account is set on the draft
 * (account.debit-notes.accounts). Approved notes are never changed.
 */
class DebitNoteAccountsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const STOCK = 1287;
    private const SERVICE = 1307;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/account/debit-notes');
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) ChartOfAccount::where('created_by', $company)->where('account_code', $code)->value('id');
    }

    /** A draft as it exists on live: saved by the old form or a purchase return, lines without account_id. */
    private function draft(array $lines, int $company = self::COMPANY): DebitNote
    {
        $vendor = (int) User::where('created_by', $company)->where('type', 'vendor')->value('id');
        $total = array_sum(array_map(fn ($line) => $line['quantity'] * $line['unit_price'], $lines));
        $note = DebitNote::forceCreate([
            'debit_note_number' => 'DN-B2-'.uniqid(), 'debit_note_date' => '2026-12-20', 'vendor_id' => $vendor, 'reason' => 'Old draft',
            'status' => 'draft', 'subtotal' => $total, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $total,
            'balance_amount' => $total, 'exchange_rate' => 1, 'creator_id' => $company, 'created_by' => $company,
        ]);
        foreach ($lines as $line) {
            $note->items()->create($line + ['item_name' => 'Line', 'discount_amount' => 0, 'tax_amount' => 0,
                'total_amount' => $line['quantity'] * $line['unit_price'], 'creator_id' => $company, 'created_by' => $company]);
        }

        return $note->fresh('items');
    }

    private function credits(DebitNote $note): array
    {
        $journal = JournalEntry::where('reference_type', 'debit_note')->where('reference_id', $note->id)->firstOrFail();

        return DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->where('credit_amount', '>', 0)
            ->pluck('credit_amount', 'account_id')->map(fn ($v) => (float) $v)->all();
    }

    private function approve(DebitNote $note)
    {
        return $this->post(route('account.debit-notes.approve', $note));
    }

    public function test_stock_line_without_or_with_unusable_account_credits_inventory(): void
    {
        $note = $this->draft([['product_id' => self::STOCK, 'quantity' => 2, 'unit_price' => 5]]);
        $this->approve($note)->assertSessionHas('success');
        $this->assertSame('approved', $note->fresh()->status);
        $this->assertEquals([$this->account('1200') => 10.0], $this->credits($note));

        // A copied account that is no longer usable (here a revenue account) is not used; Inventory is.
        $note = $this->draft([['product_id' => self::STOCK, 'quantity' => 1, 'unit_price' => 7, 'account_id' => $this->account('4100')]]);
        $this->approve($note)->assertSessionHas('success');
        $this->assertEquals([$this->account('1200') => 7.0], $this->credits($note));

        // A usable account saved on a stock line is kept (mirrors the bill).
        $note = $this->draft([['product_id' => self::STOCK, 'quantity' => 1, 'unit_price' => 3, 'account_id' => $this->account('5104')]]);
        $this->approve($note)->assertSessionHas('success');
        $this->assertEquals([$this->account('5104') => 3.0], $this->credits($note));
    }

    public function test_service_and_missing_product_lines_are_refused_never_sent_to_inventory(): void
    {
        $journals = JournalEntry::count();
        foreach ([self::SERVICE, 99999999, null] as $product) {
            $note = $this->draft([['product_id' => $product, 'quantity' => 1, 'unit_price' => 5]]);
            $this->approve($note)->assertSessionHas('error', fn ($message) => str_contains($message, 'Set a purchase account for line'));
            $this->assertSame('draft', $note->fresh()->status);
        }
        $this->assertSame($journals, JournalEntry::count(), 'nothing posted, and nothing to Inventory');
    }

    public function test_a_historical_draft_is_repaired_then_approved(): void
    {
        $note = $this->draft([['product_id' => self::SERVICE, 'quantity' => 1, 'unit_price' => 8], ['product_id' => self::STOCK, 'quantity' => 1, 'unit_price' => 2]]);
        [$service, $stock] = $note->items->pluck('id')->all();
        $this->get(route('account.debit-notes.show', $note))->assertOk()
            ->assertInertia(fn ($page) => $page->has('accountOptions')->where('accountOptions', fn ($o) => collect($o)->pluck('account_code')->contains('5104')));

        $this->approve($note)->assertSessionHas('error');
        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$service => $this->account('5104')]])->assertSessionHas('success');
        $this->assertSame($this->account('5104'), (int) DB::table('debit_note_items')->where('id', $service)->value('account_id'));
        $this->assertNull(DB::table('debit_note_items')->where('id', $stock)->value('account_id'), 'lines not sent are not changed');
        $this->assertSame(1, DB::table('audit_logs')->where('document_type', 'debit_note')->where('document_id', $note->id)->where('action', 'changed')->count());

        $this->approve($note)->assertSessionHas('success');
        $this->assertEquals([$this->account('5104') => 8.0, $this->account('1200') => 2.0], $this->credits($note));
    }

    public function test_repair_refuses_approved_notes_wrong_accounts_foreign_lines_and_other_companies(): void
    {
        $note = $this->draft([['product_id' => self::STOCK, 'quantity' => 1, 'unit_price' => 4]]);
        $line = $note->items->first()->id;

        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$line => $this->account('4100')]])->assertSessionHasErrors("accounts.$line");
        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$line => $this->account('5104', 4)]])->assertSessionHasErrors("accounts.$line");
        $other = $this->draft([['product_id' => self::STOCK, 'quantity' => 1, 'unit_price' => 1]]);
        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$other->items->first()->id => $this->account('5104')]])
            ->assertSessionHas('error', 'A line is not on this debit note.');

        $this->approve($note)->assertSessionHas('success');
        $journal = JournalEntry::where('reference_type', 'debit_note')->where('reference_id', $note->id)->firstOrFail();
        $before = DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->get()->toArray();
        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$line => $this->account('5104')]])
            ->assertSessionHas('error', 'Only the accounts of a draft debit note can be changed.');
        $this->assertNull(DB::table('debit_note_items')->where('id', $line)->value('account_id'), 'approved note unchanged');
        $this->assertEquals($before, DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->get()->toArray(), 'its journal unchanged');

        $foreign = $this->draft([['product_id' => null, 'quantity' => 1, 'unit_price' => 1]], 4);
        $this->put(route('account.debit-notes.accounts', $foreign), ['accounts' => [$foreign->items->first()->id => $this->account('5104')]])
            ->assertNotFound();
        $this->assertNull(DB::table('debit_note_items')->where('debit_note_id', $foreign->id)->value('account_id'));
    }
}
