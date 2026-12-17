<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\BulkImport\Definitions\JournalEntryDefinition;
use App\Services\ZohoMigration\ZohoJournalWriter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;

/** A closed month keeps its figures: the guard behind every posting, and closing and opening months. */
class PeriodLockTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    private PeriodLock $lock;

    private string $closedDay;

    private string $openDay;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
        $this->lock = app(PeriodLock::class);
        $this->closedDay = now()->subMonthNoOverflow()->startOfMonth()->addDays(9)->toDateString();
        $this->openDay = now()->toDateString();
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function journal(string $date, string $status = 'posted', array $values = []): JournalEntry
    {
        $journal = JournalEntry::create($values + ['journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'Manual Journal', 'description' => 'Test',
            'total_debit' => 100, 'total_credit' => 100, 'status' => $status, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        foreach ([['5200', 100, 0], ['1000', 0, 100]] as [$code, $debit, $credit]) {
            $journal->items()->create(['account_id' => $this->account($code), 'description' => 'Test', 'debit_amount' => $debit, 'credit_amount' => $credit,
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        }

        return $journal;
    }

    private function closeLastMonth(): void
    {
        $this->lock->close(substr($this->closedDay, 0, 7));
    }

    /** $work is refused and leaves the journals, balances and audit trail as they were. */
    private function assertRefused(\Closure $work, string $what): void
    {
        $state = fn () => [
            DB::table('journal_entries')->where('created_by', self::COMPANY)->selectRaw('COUNT(*) c, SUM(CRC32(CONCAT_WS("|", id, journal_date, status, total_debit, description))) s')->first(),
            DB::table('journal_entry_items')->where('created_by', self::COMPANY)->selectRaw('COUNT(*) c, SUM(CRC32(CONCAT_WS("|", id, journal_entry_id, account_id, debit_amount, credit_amount))) s')->first(),
            DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->sum('current_balance'),
            DB::table('audit_logs')->count(),
        ];
        $before = $state();
        $refused = false;
        try {
            DB::transaction($work);
        } catch (PeriodClosedException) {
            $refused = true;
        }
        $this->assertTrue($refused, "{$what} was not refused.");
        $this->assertEquals($before, $state(), "{$what} was refused but changed something.");
    }

    public function test_nothing_changes_for_a_company_without_a_closed_month(): void
    {
        $this->assertNull($this->lock->closedThrough(self::COMPANY));
        $journal = $this->journal($this->closedDay);
        $journal->update(['description' => 'Changed']);
        $journal->items()->first()->update(['description' => 'Changed']);
        $journal->items()->delete();
        $this->assertTrue($journal->delete());
    }

    public function test_posted_journals_of_a_closed_month_cannot_be_added_changed_or_removed(): void
    {
        $posted = $this->journal($this->closedDay);
        $draft = $this->journal($this->closedDay, 'draft');
        $open = $this->journal($this->openDay);
        $this->closeLastMonth();
        $line = fn (JournalEntry $journal) => $journal->items()->firstOrFail();

        foreach ([
            'A new journal' => fn () => $this->journal($this->closedDay),
            'The last day of the month' => fn () => $this->journal(now()->startOfMonth()->subDay()->toDateString()),
            'A journal long before the first closed month' => fn () => $this->journal('2001-01-01'),
            'Posting a draft' => fn () => $draft->fresh()->update(['status' => 'posted']),
            'A change of the text' => fn () => $posted->fresh()->update(['description' => 'Changed']),
            'Moving it to an open day' => fn () => $posted->fresh()->update(['journal_date' => $this->openDay]),
            'Moving an open journal into the month' => fn () => $open->fresh()->update(['journal_date' => $this->closedDay]),
            'Marking it reversed' => fn () => $posted->fresh()->update(['status' => 'reversed']),
            'Back to draft' => fn () => $posted->fresh()->update(['status' => 'draft']),
            'Deleting it' => fn () => $posted->fresh()->delete(),
            'Saving without a change' => fn () => $posted->fresh()->save(),
            'Changing a line' => fn () => $line($posted)->update(['debit_amount' => 90]),
            'Deleting a line' => fn () => $line($posted)->delete(),
            'Adding a line' => fn () => $posted->items()->create(['account_id' => $this->account('5200'), 'debit_amount' => 1, 'credit_amount' => 0, 'created_by' => self::COMPANY]),
            'Moving a line out' => fn () => $line($posted)->update(['journal_entry_id' => $open->id]),
            'Moving a line in' => fn () => $line($open)->update(['journal_entry_id' => $posted->id]),
        ] as $what => $work) {
            $this->assertRefused($work, $what);
        }

        // Drafts and the open month work as before.
        $draft->fresh()->update(['description' => 'Changed']);
        $this->journal($this->closedDay, 'draft');
        $draft->fresh()->update(['journal_date' => $this->openDay, 'status' => 'posted']);
        $open->fresh()->update(['description' => 'Changed']);
        $this->journal($this->openDay);
        $this->assertSame('posted', $draft->fresh()->status);
    }

    public function test_a_company_is_not_touched_by_the_closed_month_of_another(): void
    {
        $this->closeLastMonth();
        $this->assertNull($this->lock->closedThrough(self::OTHER));
        $this->assertTrue($this->journalExists($this->journal($this->closedDay, values: ['created_by' => self::OTHER])));
    }

    private function journalExists(JournalEntry $journal): bool
    {
        return DB::table('journal_entries')->where('id', $journal->id)->exists();
    }

    public function test_an_import_that_changes_only_the_lines_is_refused(): void
    {
        $journal = $this->journal($this->closedDay, values: ['journal_number' => 'LOCK-TEST-1']);
        $this->closeLastMonth();
        // The header stays the same, so only the account of a line would change.
        $row = ['journal_number' => 'LOCK-TEST-1', 'journal_date' => $this->closedDay, 'reference' => '', 'description' => 'Test', 'debit_account' => '5100',
            'credit_account' => '1000', 'amount' => '100', 'line_description' => 'Test', 'status' => 'posted'];
        $import = fn (array $row) => (new JournalEntryDefinition())->import($row, 'update', self::COMPANY, self::COMPANY);

        $this->assertRefused(fn () => $import($row), 'The import of other lines');
        $this->assertRefused(fn () => $import(['journal_number' => 'LOCK-TEST-2'] + $row), 'The import of a new journal');
        $this->assertSame(2, $journal->items()->count());
    }

    public function test_journals_removed_with_their_document_are_refused(): void
    {
        $this->journal($this->closedDay, values: ['reference_type' => 'stock_transfer', 'reference_id' => 999999991]);
        $this->journal($this->closedDay, values: ['reference_type' => 'petty_cash_expense', 'reference_id' => 999999992]);
        $this->journal($this->closedDay, values: ['reference_type' => 'sales_invoice', 'reference_id' => 999999993]);
        $this->closeLastMonth();
        $service = app(JournalService::class);

        $this->assertRefused(fn () => $service->deleteStockTransferJournal(999999991), 'Deleting the journal of a stock transfer');
        $this->assertRefused(fn () => $service->deletePettyCashExpenseJournal(999999992), 'Deleting the journal of petty cash spending');
        $this->assertRefused(fn () => $service->reverseInvoiceJournals('sales_invoice', 999999993, 'X', 'Test'), 'Reversing the journal of an invoice');
    }

    public function test_the_user_sees_why_and_nothing_is_saved(): void
    {
        $journal = $this->journal($this->closedDay);
        $this->closeLastMonth();
        $month = now()->parse($this->closedDay)->translatedFormat('F Y');

        $this->post(route('account.journal-entries.reverse', $journal->id), ['reason' => 'Test'])->assertSessionHas('error', fn ($text) => str_contains($text, $month.' is closed'));
        $this->assertSame('posted', $journal->fresh()->status);

        $count = DB::table('journal_entries')->count();
        $this->post(route('account.journal-entries.store'), ['journal_date' => $this->closedDay, 'reference_type' => '', 'description' => 'Test',
            'currency_code' => company_setting('defaultCurrency', self::COMPANY), 'exchange_rate' => 1, 'items' => [
            ['account_id' => $this->account('5200'), 'description' => '', 'debit_amount' => 10, 'credit_amount' => 0],
            ['account_id' => $this->account('1000'), 'description' => '', 'debit_amount' => 0, 'credit_amount' => 10],
        ]])->assertRedirect('/dashboard')->assertSessionHas('error', fn ($text) => str_contains($text, $month.' is closed'));
        $this->assertSame($count, DB::table('journal_entries')->count());

        $response = (new PeriodClosedException('Closed'))->render(request()->create('/api/x'));
        $this->assertSame([422, 'Closed'], [$response->getStatusCode(), $response->getData()->message]);
    }

    public function test_months_are_closed_in_order_and_opened_from_the_last(): void
    {
        $base = now()->startOfMonth();
        $months = [$base->copy()->subMonths(3)->format('Y-m'), $base->copy()->subMonths(2)->format('Y-m'), $base->copy()->subMonth()->format('Y-m')];
        $first = substr(DB::table('journal_entries')->where('created_by', self::COMPANY)->where('status', 'posted')->min('journal_date'), 0, 7);
        $refused = function (\Closure $work, string $message) {
            try {
                $work();
            } catch (\RuntimeException $exception) {
                return $this->assertStringContainsString($message, $exception->getMessage());
            }
            $this->fail("Not refused: {$message}");
        };
        $records = fn (string $action) => AuditLog::where('company_id', self::COMPANY)->where('document_type', 'accounting_period')->where('action', $action)
            ->orderBy('id')->pluck('document_number')->all();

        $refused(fn () => $this->lock->close($base->format('Y-m')), 'that is over');
        $refused(fn () => $this->lock->close('2026-13'), 'valid month');
        $refused(fn () => $this->lock->reopen($months[2], 'Test'), 'last closed month');

        $this->lock->close($months[1]);
        $this->assertSame($base->copy()->subMonth()->subDay()->toDateString(), $this->lock->closedThrough(self::COMPANY));
        $closed = $records('closed');
        $this->assertSame([min($first, $months[1]), $months[1]], [$closed[0], end($closed)]);
        $this->assertSame(count($closed), count(array_unique($closed)));

        $refused(fn () => $this->lock->close($months[0]), 'already closed');
        $this->lock->close($months[2]);
        $refused(fn () => $this->lock->reopen($months[1], 'Test'), 'last closed month');
        $refused(fn () => $this->lock->reopen($months[2], '  '), 'reason');
        $this->lock->reopen($months[2], 'A late bill');
        $this->assertSame([$months[2]], $records('reopened'));

        $log = AuditLog::where('document_type', 'accounting_period')->where('action', 'reopened')->latest('id')->first();
        $this->assertSame([self::COMPANY, self::COMPANY, 'A late bill'], [(int) $log->company_id, (int) $log->user_id, $log->new_values['reason']]);
        $this->assertTrue($this->journalExists($this->journal($base->copy()->subDay()->toDateString())));

        // Opening every month leaves the company as it was before the first closing.
        foreach (array_reverse($closed) as $month) {
            $this->lock->reopen($month, 'Test');
        }
        $this->assertNull($this->lock->closedThrough(self::COMPANY));
        $this->assertNull(DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->value('closed_from'));
    }

    public function test_an_unbalanced_journal_blocks_the_closing(): void
    {
        $journal = $this->journal($this->closedDay, values: ['journal_number' => 'LOCK-TEST-3']);
        DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->where('debit_amount', 100)->update(['debit_amount' => 99]);
        $this->expectExceptionMessage('LOCK-TEST-3');
        $this->closeLastMonth();
    }

    public function test_accounts_keep_what_the_reports_of_closed_months_use(): void
    {
        $this->journal($this->closedDay);
        $used = ChartOfAccount::findOrFail($this->account('5200'));
        $free = ChartOfAccount::create(['account_code' => '5998', 'account_name' => 'Lock test', 'level' => 1, 'normal_balance' => 'debit', 'opening_balance' => 0,
            'current_balance' => 0, 'is_active' => true, 'account_type_id' => $used->account_type_id, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $otherType = AccountType::where('created_by', self::COMPANY)->where('id', '!=', $used->account_type_id)->firstOrFail();
        $type = $used->accountType;
        $new = fn (float $opening) => ChartOfAccount::create(['opening_balance' => $opening, 'account_code' => '599'.(int) ($opening > 0), 'account_name' => 'Lock test 2']
            + $free->only(['level', 'normal_balance', 'current_balance', 'is_active', 'account_type_id', 'creator_id', 'created_by']));
        $category = DB::table('account_categories')->where('id', '!=', $type->category_id)->value('id');

        // Before the first closing everything can change.
        $used->update(['opening_balance' => 5]);
        $used->update(['opening_balance' => 0]);
        $this->closeLastMonth();

        foreach ([
            'An opening balance' => fn () => $free->fresh()->update(['opening_balance' => 5]),
            'A new account with an opening balance' => fn () => $new(5),
            'The normal balance' => fn () => $used->fresh()->update(['normal_balance' => 'credit']),
            'The type' => fn () => $used->fresh()->update(['account_type_id' => $otherType->id]),
            'The code' => fn () => $used->fresh()->update(['account_code' => '5999']),
            'The category of a type' => fn () => $type->fresh()->update(['category_id' => $category]),
            'The code of a type' => fn () => $type->fresh()->update(['code' => 'LOCK']),
        ] as $what => $work) {
            $this->assertRefused($work, $what);
        }

        $used->fresh()->update(['account_name' => 'Another name', 'description' => 'Changed']);
        $type->fresh()->update(['name' => 'Another name']);
        $free->fresh()->update(['account_code' => '5997', 'normal_balance' => 'credit', 'account_type_id' => $otherType->id]);
        $new(0);
        $this->assertSame('Another name', $used->fresh()->account_name);

        // The form sends every field, so saving it without a change must go through, and a refusal must be explained.
        $form = fn (array $change) => $this->put(route('account.chart-of-accounts.update', $used->id), $change + ['account_code' => $used->account_code, 'account_name' => 'Name',
            'parent_account_id' => null, 'normal_balance' => $used->normal_balance, 'opening_balance' => '0.00', 'current_balance' => $used->fresh()->current_balance, 'is_active' => true,
            'description' => '', 'account_type_id' => (string) $used->account_type_id]);
        $form([])->assertSessionHas('success');
        $form(['opening_balance' => 10])->assertSessionHas('error', fn ($text) => str_contains($text, 'opening balance cannot be changed'));
    }

    public function test_the_zoho_tool_and_the_repair_command_are_refused_too(): void
    {
        $account = fn (string $code) => ChartOfAccount::findOrFail($this->account($code));
        $zoho = fn (string $date) => app(ZohoJournalWriter::class)->post(['journal_number' => 'ZOHO-LOCK-'.$date, 'journal_date' => $date, 'reference_type' => 'zoho', 'description' => 'Test'], [
            ['account' => $account('5200'), 'debit' => 10.0, 'credit' => 0.0, 'description' => 'Test'], ['account' => $account('1000'), 'debit' => 0.0, 'credit' => 10.0, 'description' => 'Test']], self::COMPANY, self::COMPANY);
        // Repair what the local data needs first, then a posted expense of the closed month without its journal.
        Artisan::call('double-entry:repair-reports', ['--company' => self::COMPANY]);
        $expense = Expense::create(['expense_number' => 'LOCK-FIX', 'expense_date' => $this->closedDay, 'amount' => 25, 'status' => 'posted', 'chart_of_account_id' => $this->account('5200'),
            'bank_account_id' => DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id'),
            'category_id' => DB::table('expense_categories')->where('created_by', self::COMPANY)->value('id')]);
        $expense->forceFill(['creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'status' => 'posted'])->save();
        $this->closeLastMonth();

        $this->assertRefused(fn () => $zoho($this->closedDay), 'The Zoho tool');
        $this->assertSame('posted', $zoho($this->openDay)->status);

        $this->assertSame(1, Artisan::call('double-entry:repair-reports', ['--company' => self::COMPANY]));
        $this->assertStringContainsString("Expense {$expense->id}:", $output = Artisan::output());
        $this->assertStringContainsString('is closed', $output);
        $this->assertFalse(JournalEntry::where('reference_type', 'expense')->where('reference_id', $expense->id)->exists());
        $this->assertFalse(DB::table('bank_transactions')->where('reference_number', 'LOCK-FIX')->exists());
    }

    public function test_a_closing_without_its_audit_record_does_not_happen(): void
    {
        AuditLog::creating(fn () => throw new \LogicException('audit broken'));
        try {
            $this->closeLastMonth();
            $this->fail('Closed without a record.');
        } catch (\LogicException) {
            $this->assertNull($this->lock->closedThrough(self::COMPANY));
        }
    }

    public function test_a_new_company_gets_its_row_at_the_first_posting(): void
    {
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->delete();
        $this->journal($this->openDay);
        $this->assertSame(1, DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->count());
    }

    /**
     * Queries pass by the models, so each one that changes journals or their lines has to be looked at. Draft-only ones and
     * those behind PeriodLock are listed; a new one fails here until it checks the month and is added.
     */
    public function test_no_unknown_query_changes_journals(): void
    {
        $known = [
            'app/Services/BulkImport/Definitions/JournalEntryDefinition.php' => 1,
            'packages/workdo/Account/src/Services/JournalService.php' => 2,
            'packages/workdo/DoubleEntry/src/Http/Controllers/ManualJournalEntryController.php' => 2,
        ];
        $found = [];
        foreach ([base_path('app'), ...glob(base_path('packages/workdo/*/src'))] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                if ($file->getExtension() !== 'php' || str_contains($path, '/Migrations/')) {
                    continue;
                }
                $code = file_get_contents($file->getPathname());
                $count = preg_match_all('/(?:JournalEntry(?:Item)?::(?:query\(\)->)?where|table\([\'"]journal_entr(?:ies|y_items)[\'"]\))[^;]*?->(?:update|delete|insert\w*|upsert|increment|decrement)\(/s', $code)
                    + (preg_match('/\bJournalEntry\b/', $code) ? preg_match_all('/\$(?:journal\w*|entry)->items\(\)->(?:update|delete)\(/', $code) : 0)
                    + preg_match_all('/journal\w*->(?:updateQuietly|saveQuietly|deleteQuietly)\(/i', $code);
                if ($count) {
                    $found[$path] = $count;
                }
            }
        }
        ksort($found);
        ksort($known);
        $this->assertSame($known, $found);
    }
}
