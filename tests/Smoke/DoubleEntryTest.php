<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;

/** Double Entry 5.3: draft journals follow the journal permissions, stay inside the company, and count only once posted. */
class DoubleEntryTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function accounts(int $company = self::COMPANY): array
    {
        return ChartOfAccount::where('created_by', $company)->where('is_active', 1)->orderBy('account_code')->limit(2)->get()->all();
    }

    private function form(array $extra = []): array
    {
        [$a, $b] = $this->accounts();

        return $extra + ['journal_date' => '2026-03-05', 'reference_type' => '', 'description' => 'Draft ' . uniqid(), 'items' => [
            ['account_id' => $a->id, 'description' => '', 'debit_amount' => '100.10', 'credit_amount' => ''],
            ['account_id' => $b->id, 'description' => '', 'debit_amount' => '', 'credit_amount' => '100.10'],
        ]];
    }

    private function draft(): JournalEntry
    {
        $this->post(route('double-entry.manual-journal-entries.store'), $form = $this->form())->assertSessionHasNoErrors()->assertSessionHas('success');

        return JournalEntry::where('description', $form['description'])->firstOrFail();
    }

    public function test_a_draft_is_made_edited_and_posted_once(): void
    {
        [$a] = $this->accounts();
        $balance = (float) $a->current_balance;
        $sign = $a->normal_balance === 'debit' ? 1 : -1;
        $draft = $this->draft();
        $this->assertSame(['draft', 'manual', self::COMPANY], [$draft->status, $draft->entry_type, (int) $draft->created_by]);
        $this->assertSame(2, $draft->items()->count());

        $this->get(route('double-entry.manual-journal-entries.create'))->assertOk();
        $shown = $this->get(route('double-entry.manual-journal-entries.edit', $draft->id))->assertOk()->inertiaProps('entry');
        $this->assertSame('2026-03-05', $shown['journal_date']);

        // A draft is in the journal list, but not in the ledger.
        $this->get(route('double-entry.ledger-summary.index', ['view' => 'journals', 'search' => $draft->description]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('DoubleEntry/LedgerSummary/Journals', false)->has('entries.data', 1)->where('entries.data.0.journal_date', '2026-03-05'));
        $this->get(route('double-entry.ledger-summary.index', ['search' => $draft->description]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('DoubleEntry/LedgerSummary/Index', false)->has('entries.data', 0));

        $this->put(route('double-entry.manual-journal-entries.update', $draft->id), $this->form(['description' => $draft->description, 'journal_date' => $shown['journal_date']]))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(2, $draft->items()->count());

        $this->post(route('double-entry.manual-journal-entries.post', $draft->id))->assertSessionHas('success');
        $this->post(route('double-entry.manual-journal-entries.post', $draft->id))->assertSessionHas('error');
        $this->assertSame('posted', $draft->refresh()->status);
        $this->assertEqualsWithDelta($balance + $sign * 100.10, (float) $a->fresh()->current_balance, 0.001);
        $this->get(route('double-entry.ledger-summary.index', ['search' => $draft->description]))->assertInertia(fn ($page) => $page->has('entries.data', 2));

        // Posted journals can no longer be changed here.
        $this->put(route('double-entry.manual-journal-entries.update', $draft->id), $this->form())->assertSessionHas('error');
        $this->delete(route('double-entry.manual-journal-entries.destroy', $draft->id))->assertSessionHas('error');
        $this->assertDatabaseHas('journal_entries', ['id' => $draft->id, 'status' => 'posted']);

        $second = $this->draft();
        $this->delete(route('double-entry.manual-journal-entries.destroy', $second->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('journal_entries', ['id' => $second->id]);
    }

    public function test_unbalanced_or_foreign_lines_are_refused(): void
    {
        [$foreign] = $this->accounts(self::OTHER_COMPANY);
        $store = route('double-entry.manual-journal-entries.store');

        $form = $this->form();
        $form['items'][0]['account_id'] = $foreign->id;
        $this->post($store, $form)->assertSessionHasErrors('items.0.account_id');

        $form = $this->form();
        $form['items'][0]['debit_amount'] = '100.11';
        $this->post($store, $form)->assertSessionHasErrors('items');

        $form = $this->form();
        $form['items'][0]['credit_amount'] = '5';
        $this->post($store, $form)->assertSessionHasErrors('items');

        $ids = collect($this->get(route('double-entry.manual-journal-entries.create'))->inertiaProps('accounts'))->pluck('id');
        $this->assertSame([self::COMPANY], ChartOfAccount::whereIn('id', $ids)->distinct()->pluck('created_by')->map(fn ($id) => (int) $id)->all());

        $other = JournalEntry::create(['journal_date' => '2026-01-01', 'entry_type' => 'manual', 'reference_type' => 'x', 'description' => 'Other company', 'total_debit' => 1, 'total_credit' => 1,
            'status' => 'draft', 'creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY]);
        $this->get(route('double-entry.manual-journal-entries.edit', $other->id))->assertNotFound();
        $this->post(route('double-entry.manual-journal-entries.post', $other->id))->assertNotFound();
        $this->delete(route('double-entry.manual-journal-entries.destroy', $other->id))->assertNotFound();
        $this->get(route('double-entry.ledger-summary.index', ['view' => 'journals', 'search' => 'Other company']))->assertInertia(fn ($page) => $page->has('entries.data', 0));
    }

    public function test_staff_without_journal_permissions_cannot_touch_journals(): void
    {
        $draft = $this->draft();
        $staff = User::forceCreate(['name' => 'Ledger Staff', 'email' => 'ledger-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::where('name', 'manage-ledger-summary')->get());
        $form = $this->form();
        $this->signIn($staff);

        $this->get(route('double-entry.ledger-summary.index', ['view' => 'journals']))->assertOk();
        $this->get(route('double-entry.manual-journal-entries.create'))->assertRedirect();
        $this->get(route('double-entry.manual-journal-entries.edit', $draft->id))->assertRedirect();
        $this->post(route('double-entry.manual-journal-entries.store'), $form)->assertSessionHas('error');
        $this->put(route('double-entry.manual-journal-entries.update', $draft->id), $form)->assertSessionHas('error');
        $this->post(route('double-entry.manual-journal-entries.post', $draft->id))->assertSessionHas('error');
        $this->delete(route('double-entry.manual-journal-entries.destroy', $draft->id))->assertSessionHas('error');
        $this->assertDatabaseHas('journal_entries', ['id' => $draft->id, 'status' => 'draft']);
        $this->assertDatabaseMissing('journal_entries', ['description' => $form['description']]);
    }

    public function test_another_companys_balance_sheet_cannot_be_finalized_or_noted(): void
    {
        $id = DB::table('balance_sheets')->insertGetId(['balance_sheet_date' => '2026-01-01', 'financial_year' => '2026', 'total_assets' => 0, 'total_liabilities' => 0, 'total_equity' => 0,
            'is_balanced' => 1, 'status' => 'draft', 'creator_id' => self::OTHER_COMPANY, 'created_by' => self::OTHER_COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('double-entry.balance-sheets.finalize', $id))->assertNotFound();
        $this->post(route('double-entry.balance-sheets.add-note', $id), ['note_title' => 'x', 'note_content' => 'x'])->assertNotFound();
        $this->assertDatabaseHas('balance_sheets', ['id' => $id, 'status' => 'draft']);
        $this->assertDatabaseMissing('balance_sheet_notes', ['balance_sheet_id' => $id]);
    }

    public function test_report_pages_open_and_ignore_unknown_sort_columns(): void
    {
        foreach (['double-entry.ledger-summary.index', 'double-entry.balance-sheets.list', 'double-entry.balance-sheets.comparisons'] as $name) {
            $this->get(route($name, ['sort' => 'no_such_column', 'direction' => 'sideways']))->assertOk();
        }
        $this->get(route('double-entry.ledger-summary.index', ['sort' => 'account_code', 'direction' => 'asc']))->assertOk();
        $this->get(route('double-entry.ledger-summary.excel'))->assertOk();
        $this->get(route('double-entry.trial-balance.index'))->assertOk();
        $this->get(route('double-entry.profit-loss.index'))->assertOk();
        $this->get(route('double-entry.reports.index'))->assertOk();
    }
}
