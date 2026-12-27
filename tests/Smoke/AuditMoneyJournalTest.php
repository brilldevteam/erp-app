<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Services\StorageConfigService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Workdo\Account\Events\UpdateBudgetSpending;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Revenue;
use Workdo\Account\Services\JournalService;
use Workdo\DoubleEntry\Services\BalanceSheetService;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/** Every money, petty cash and journal action, sent through its real route, leaves the right audit record. */
class AuditMoneyJournalTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const PETTY = 'petty-cash-management.';

    private array $banks;

    private string $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->banks = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->orderBy('id')->pluck('id')->all();
        $this->currency = DB::table('sales_invoices')->where('created_by', self::COMPANY)->whereNotNull('base_currency_code')->value('base_currency_code')
            ?: company_setting('defaultCurrency', self::COMPANY);
    }

    private function account(string $code): int
    {
        return DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function balance(string $code): float
    {
        return (float) DB::table('chart_of_accounts')->where('id', $this->account($code))->value('current_balance');
    }

    private function entry(string $kind, array $extra = []): array
    {
        return $extra + ["{$kind}_date" => now()->toDateString(), 'bank_account_id' => $this->banks[0], 'amount' => 100, 'description' => 'Audit', 'reference_number' => null,
            'category_id' => DB::table("{$kind}_categories")->where('created_by', self::COMPANY)->value('id'),
            'chart_of_account_id' => $this->account($kind === 'expense' ? '5200' : '4100')];
    }

    private function transfer(): BankTransfer
    {
        return $this->make(BankTransfer::class, ['transfer_date' => now(), 'from_account_id' => $this->banks[0], 'to_account_id' => $this->banks[1],
            'transfer_number' => 'BT-AUDIT-'.uniqid(), 'transfer_amount' => 50, 'transfer_charges' => 0, 'description' => 'Audit', 'status' => 'pending']);
    }

    public function test_expense_and_revenue_actions(): void
    {
        foreach (['expense' => Expense::class, 'revenue' => Revenue::class] as $kind => $class) {
            $money = ['currency_code' => $this->currency, 'exchange_rate' => 1];
            $this->ok($this->post(route("account.{$kind}s.store"), $this->entry($kind) + $money));
            $this->assertSame(["{$kind} created"], $this->recorded(true));
            $entry = $class::findOrFail($this->last($kind)->document_id);
            $this->assertSame($entry->{"{$kind}_number"}, $this->last($kind)->document_number);

            $this->ok($this->put(route("account.{$kind}s.update", $entry), $this->entry($kind, ['amount' => 70]) + $money));
            $this->assertSame(["{$kind} changed"], $this->recorded(true));
            $this->assertEquals([100, 70], [$this->last($kind)->old_values['amount'], $this->last($kind)->new_values['amount']]);

            $this->ok($this->post(route("account.{$kind}s.approve", $entry)));
            $this->ok($this->post(route("account.{$kind}s.post", $entry)));
            $this->assertSame(["{$kind} approved", "{$kind} posted", 'journal_entry created'], $this->sorted($this->recorded(true)));
            $journal = $this->last('journal_entry')->new_values;
            $this->assertSame([$kind, $entry->id], [$journal['reference_type'], $journal['reference_id']]);
            $this->assertCount(2, $journal['items']);

            $this->ok($this->delete(route("account.{$kind}s.destroy", $this->make($class, $this->entry($kind, ['status' => 'draft'])))));
            $this->assertSame(["{$kind} deleted"], $this->recorded(true));
        }
    }

    /** "expense" sorts before "journal_entry" but "revenue" after it. */
    private function sorted(array $records): array
    {
        usort($records, fn ($a, $b) => [str_starts_with($a, 'journal_entry'), $a] <=> [str_starts_with($b, 'journal_entry'), $b]);

        return $records;
    }

    /** Approving a posted entry again opened it for a second posting, and a second payment from the bank. */
    public function test_a_posted_entry_cannot_be_approved_again(): void
    {
        foreach (['expense' => Expense::class, 'revenue' => Revenue::class] as $kind => $class) {
            $entry = $this->make($class, $this->entry($kind, ['status' => 'posted']));

            $this->post(route("account.{$kind}s.approve", $entry))->assertSessionHas('error');

            $this->assertSame('posted', $entry->fresh()->status);
            $this->assertSame([], $this->recorded(true));
        }
    }

    public function test_bank_transfer_actions(): void
    {
        $request = ['transfer_date' => now()->toDateString(), 'from_account_id' => $this->banks[0], 'to_account_id' => $this->banks[1], 'transfer_amount' => 50,
            'transfer_charges' => 2, 'reference_number' => null, 'description' => 'Audit'];
        $this->ok($this->post(route('account.bank-transfers.store'), $request));
        $this->assertSame(['bank_transfer created'], $this->recorded(true));
        $transfer = BankTransfer::findOrFail($this->last('bank_transfer')->document_id);

        $this->ok($this->put(route('account.bank-transfers.update', $transfer), ['transfer_amount' => 60] + $request));
        $this->ok($this->post(route('account.bank-transfers.process', $transfer)));
        $this->assertSame(['bank_transfer changed', 'bank_transfer completed', 'journal_entry created'], $this->recorded(true));
        $this->assertNotNull($this->last('bank_transfer')->new_values['journal_entry_id']);

        $this->ok($this->delete(route('account.bank-transfers.destroy', $this->transfer())));
        $this->assertSame(['bank_transfer deleted'], $this->recorded(true));

        $this->checkFailure = false; // the trigger below works once
        $broken = $this->transfer();
        $stop = true;
        DB::listen(function ($query) use (&$stop) {
            if ($stop && str_starts_with($query->sql, 'insert into `journal_entry_items`')) {
                $stop = false;
                throw new \RuntimeException('Stopped on purpose');
            }
        });
        $this->post(route('account.bank-transfers.process', $broken))->assertSessionHas('error');
        $this->assertSame(['bank_transfer failed'], $this->recorded(true));
        $this->assertSame('failed', $broken->fresh()->status);
    }

    public function test_bank_reconciliation_actions(): void
    {
        $account = DB::table('bank_accounts')->where('id', $this->banks[0])->value('gl_account_id');
        $this->ok($this->post(route('account.bank-reconciliations.store'), ['gl_account_id' => $account, 'start_date' => now()->toDateString(), 'statement_date' => now()->toDateString(),
            'statement_balance' => 1, 'item_ids' => [], 'difference_reason' => 'Audit test']));
        $this->assertSame(['bank_reconciliation created'], $this->recorded(true));
        $this->assertSame('Audit test', $this->last('bank_reconciliation')->new_values['difference_reason']);

        $this->ok($this->post(route('account.bank-reconciliations.undo', BankReconciliation::where('created_by', self::COMPANY)->latest('id')->value('id'))));
        $this->assertSame(['bank_reconciliation undone'], $this->recorded(true));
        $this->assertEquals([self::COMPANY, 'undone'], [$this->last('bank_reconciliation')->new_values['undone_by'], $this->last('bank_reconciliation')->new_values['status']]);
    }

    private function journalRequest(int $amount): array
    {
        return ['journal_date' => now()->toDateString(), 'description' => 'Audit journal', 'reference_type' => null, 'currency_code' => $this->currency, 'exchange_rate' => 1, 'items' => [
            ['account_id' => $this->account('5200'), 'description' => 'Debit', 'debit_amount' => $amount, 'credit_amount' => 0],
            ['account_id' => $this->account('1000'), 'description' => 'Credit', 'debit_amount' => 0, 'credit_amount' => $amount],
        ]];
    }

    public function test_a_bank_line_marked_as_reconciled(): void
    {
        $line = DB::table('bank_transactions')->where('created_by', self::COMPANY)->value('id');
        DB::table('bank_transactions')->where('id', $line)->update(['reconciliation_status' => 'unreconciled']);

        $this->ok($this->post(route('account.bank-transactions.mark-reconciled', $line)));
        $this->assertSame(['bank_transaction reconciled'], $this->recorded(true));
        $this->assertSame([['reconciliation_status' => 'unreconciled'], ['reconciliation_status' => 'reconciled']], [$this->last('bank_transaction')->old_values, $this->last('bank_transaction')->new_values]);

        $this->post(route('account.bank-transactions.mark-reconciled', $line))->assertSessionHas('error');
        $this->assertSame([], $this->recorded(true));
    }

    public function test_manual_journal_actions(): void
    {
        $manual = 'double-entry.manual-journal-entries.';
        $this->ok($this->post(route("{$manual}store"), $this->journalRequest(10)));
        $this->assertSame(['journal_entry created'], $this->recorded(true));
        $journal = JournalEntry::findOrFail($this->last('journal_entry')->document_id);

        $this->ok($this->put(route("{$manual}update", $journal->id), $this->journalRequest(20)));
        $log = $this->last('journal_entry');
        $this->assertEquals([10, 20], [$log->old_values['items'][0]['debit_amount'], $log->new_values['items'][0]['debit_amount']]);
        $this->ok($this->post(route("{$manual}post", $journal->id)));
        $this->assertSame(['journal_entry changed', 'journal_entry posted'], $this->recorded(true));

        $this->ok($this->post(route('account.journal-entries.reverse', $journal), ['reason' => 'Audit test']));
        $this->assertSame(['journal_entry created', 'journal_entry reversed'], $this->recorded(true));
        $this->assertSame([['status' => 'posted'], ['status' => 'reversed']], [$this->last('journal_entry')->old_values, $this->last('journal_entry')->new_values]);

        $this->ok($this->post(route('account.journal-entries.store'), $this->journalRequest(5)));
        $this->assertSame(['journal_entry created'], $this->recorded(true));

        foreach (["{$manual}destroy", 'account.journal-entries.destroy'] as $route) {
            $this->ok($this->post(route("{$manual}store"), $this->journalRequest(10)));
            $this->assertSame(['journal_entry created'], $this->recorded(true));
            $this->ok($this->delete(route($route, $this->last('journal_entry')->document_id)));
            $this->assertSame(['journal_entry deleted'], $this->recorded(true));
            $this->assertCount(2, $this->last('journal_entry')->old_values['items']);
        }
    }

    public function test_the_year_end_journal_is_recorded(): void
    {
        app(BalanceSheetService::class)->performYearEndClose('2098', '2098-12-31');

        [$log, $close] = AuditLog::where('id', '>', $this->lastId)->orderBy('id')->get()->all();
        $this->assertSame(['journal_entry', 'created', 'year_end_close'], [$log->document_type, $log->action, $log->new_values['reference_type']]);

        // One record says which opening balances the close has changed.
        $this->assertSame(['year_end_close', 'closed', '2098'], [$close->document_type, $close->action, $close->document_number]);
        $this->assertNotEmpty($close->new_values['accounts']);
        foreach ($close->new_values['accounts'] as $line) {
            $this->assertEquals(DB::table('chart_of_accounts')->where('id', $line['account_id'])->value('opening_balance'), round((float) $line['opening_balance'], 2));
            $this->assertArrayHasKey($line['account_id'], $close->labels['account_id']);
        }
        $this->assertSame(2, AuditLog::where('id', '>', $this->lastId)->count());
    }

    private function category(): PettyCashCategory
    {
        return $this->make(PettyCashCategory::class, ['name' => 'Audit '.uniqid(), 'account_id' => $this->account('5200')]);
    }

    /** An approved fund that is the newest one, so spending is taken from it. */
    private function fund(): PettyCash
    {
        return $this->make(PettyCash::class, ['date' => '2099-01-01', 'opening_balance' => 0, 'added_amount' => 500, 'total_balance' => 500, 'total_expense' => 0,
            'closing_balance' => 500, 'status' => 1, 'bank_account_id' => $this->banks[0]]);
    }

    public function test_petty_cash_fund_actions(): void
    {
        $request = ['date' => '2099-01-01', 'added_amount' => 40, 'remarks' => 'Audit', 'bank_account_id' => $this->banks[0]];
        $this->ok($this->post(route(self::PETTY.'petty-cashes.store'), $request));
        $fund = PettyCash::findOrFail($this->last('petty_cash_fund')->document_id);
        $this->ok($this->put(route(self::PETTY.'petty-cashes.update', $fund), ['added_amount' => 45] + $request));
        $this->assertSame(['petty_cash_fund changed', 'petty_cash_fund created'], $this->recorded(true));

        $this->ok($this->post(route(self::PETTY.'petty-cashes.approve', $fund)));
        $this->assertSame(['journal_entry created', 'petty_cash_fund approved'], $this->recorded(true));

        $this->ok($this->post(route(self::PETTY.'petty-cashes.store'), ['date' => '2099-01-02'] + $request));
        $this->ok($this->delete(route(self::PETTY.'petty-cashes.destroy', $this->last('petty_cash_fund')->document_id)));
        $this->assertSame(['petty_cash_fund created', 'petty_cash_fund deleted'], $this->recorded(true));
    }

    public function test_petty_cash_request_actions(): void
    {
        $fund = $this->fund();
        $request = ['user_id' => self::COMPANY, 'categorie_id' => $this->category()->id, 'requested_amount' => 30, 'request_date' => now()->toDateString(), 'remarks' => 'Audit'];
        $name = self::PETTY.'petty-cash-requests.';
        $this->ok($this->post(route("{$name}store"), $request));
        $pending = PettyCashRequest::findOrFail($this->last('petty_cash_request')->document_id);
        $this->ok($this->put(route("{$name}update", $pending), ['requested_amount' => 25] + $request));
        $this->assertSame(['petty_cash_request changed', 'petty_cash_request created'], $this->recorded(true));

        $this->ok($this->put(route("{$name}update-status", $pending), ['status' => '1', 'approved_amount' => 25]));
        $this->assertSame(['journal_entry created', 'petty_cash_expense created', 'petty_cash_fund spending_added', 'petty_cash_request approved'], $this->recorded(true));
        $this->assertEquals([500, 475], [$this->last('petty_cash_fund')->old_values['closing_balance'], $this->last('petty_cash_fund')->new_values['closing_balance']]);

        $this->ok($this->delete(route("{$name}destroy", $pending)));
        $this->assertSame(['journal_entry deleted', 'petty_cash_expense deleted', 'petty_cash_fund spending_returned', 'petty_cash_request deleted'], $this->recorded(true));
        $this->assertCount(2, $this->last('journal_entry')->old_values['items']);
        $this->assertEquals(500, $fund->fresh()->closing_balance);

        $this->ok($this->post(route("{$name}store"), $request));
        $this->ok($this->put(route("{$name}update-status", $this->last('petty_cash_request')->document_id), ['status' => '2', 'rejection_reason' => 'No']));
        $this->assertSame(['petty_cash_request created', 'petty_cash_request rejected'], $this->recorded(true));
    }

    public function test_bulk_petty_cash_request_actions(): void
    {
        $this->fund();
        $line = ['date' => now()->toDateString(), 'category_id' => $this->category()->id, 'amount' => 10, 'description' => 'Audit'];
        $form = fn (array $lines, bool $submit) => ['user_id' => self::COMPANY, 'request_date' => now()->toDateString(), 'submit' => $submit ? 1 : 0, 'lines' => $lines];
        $name = self::PETTY.'petty-cash-requests.bulk.';

        $this->ok($this->post(route("{$name}store"), $form([$line, $line], false)));
        $this->assertSame(['petty_cash_request created'], $this->recorded(true));
        $this->assertCount(2, $this->last('petty_cash_request')->new_values['lines']);
        $bulk = PettyCashRequest::findOrFail($this->last('petty_cash_request')->document_id);

        $ids = $bulk->lines()->pluck('id');
        $lines = [['id' => $ids[1], 'amount' => 15] + $line];
        $this->ok($this->post(route("{$name}update", $bulk), $form($lines, false)));
        $this->assertSame(['petty_cash_request changed'], $this->recorded(true));
        $this->assertCount(1, $this->last('petty_cash_request')->new_values['lines']);

        $this->ok($this->post(route("{$name}update", $bulk), $form($lines, true)));
        $this->ok($this->post(route("{$name}decide", $bulk), ['action' => 'return', 'reason' => 'Wrong']));
        $this->ok($this->post(route("{$name}update", $bulk), $form($lines, true)));
        $this->ok($this->post(route("{$name}decide", $bulk), ['action' => 'approve']));
        $this->assertSame(['journal_entry created', 'petty_cash_expense created', 'petty_cash_fund spending_added', 'petty_cash_request approved', 'petty_cash_request returned',
            'petty_cash_request submitted', 'petty_cash_request submitted'], $this->recorded(true));

        $this->ok($this->post(route("{$name}store"), $form([$line], true)));
        $this->ok($this->post(route("{$name}decide", $this->last('petty_cash_request')->document_id), ['action' => 'reject']));
        $this->assertSame(['petty_cash_request created', 'petty_cash_request rejected'], $this->recorded(true));
    }

    public function test_reimbursement_actions(): void
    {
        $this->fund();
        $request = ['user_id' => self::COMPANY, 'category_id' => $this->category()->id, 'amount' => 30, 'request_date' => now()->toDateString(), 'description' => 'Audit'];
        $name = self::PETTY.'reimbursements.';
        $this->ok($this->post(route("{$name}store"), $request + ['receipt_path' => UploadedFile::fake()->create('audit.pdf', 5, 'application/pdf')]));
        $reimbursement = PettyCashReimbursement::findOrFail($this->last('petty_cash_reimbursement')->document_id);
        Storage::disk(StorageConfigService::getActiveDisk())->delete('media/'.$reimbursement->receipt_path);

        $this->ok($this->put(route("{$name}update", $reimbursement), ['amount' => 20] + $request));
        $this->assertSame(['petty_cash_reimbursement changed', 'petty_cash_reimbursement created'], $this->recorded(true));
        $this->ok($this->put(route("{$name}update-status", $reimbursement), ['status' => '1', 'approved_amount' => 20]));
        $this->assertSame(['journal_entry created', 'petty_cash_expense created', 'petty_cash_fund spending_added', 'petty_cash_reimbursement approved'], $this->recorded(true));
        $this->ok($this->delete(route("{$name}destroy", $reimbursement)));
        $this->assertSame(['journal_entry deleted', 'petty_cash_expense deleted', 'petty_cash_fund spending_returned', 'petty_cash_reimbursement deleted'], $this->recorded(true));

        $other = $this->make(PettyCashReimbursement::class, $request + ['status' => 0]);
        $this->ok($this->put(route("{$name}update-status", $other), ['status' => '2', 'rejection_reason' => 'No']));
        $this->assertSame(['petty_cash_reimbursement rejected'], $this->recorded(true));
    }

    /** The budget step is not part of the books: when it fails, the journal keeps its account balances and its record. */
    public function test_a_budget_failure_does_not_skip_balances_or_the_record(): void
    {
        Event::listen(UpdateBudgetSpending::class, fn () => throw new \RuntimeException('Budget stopped on purpose'));
        $fund = $this->fund();
        $before = $this->balance('1005');

        app(JournalService::class)->approvePettyCashJournal($fund);

        $log = AuditLog::where('id', '>', $this->lastId)->sole();
        $this->assertSame(['journal_entry', 'created'], [$log->document_type, $log->action]);
        $this->assertEqualsWithDelta($before + 500, $this->balance('1005'), 0.001);
    }

    public function test_the_journal_of_a_salary_is_restricted(): void
    {
        $journal = $this->make(JournalEntry::class, ['journal_date' => now(), 'entry_type' => 'automatic', 'reference_type' => 'payroll', 'description' => 'Salary',
            'total_debit' => 0, 'total_credit' => 0, 'status' => 'posted']);

        app(JournalService::class)->updateAccountBalances($journal);

        $this->assertSame(0, AuditLog::where('id', '>', $this->lastId)->count());
        $this->assertSame('journal_entry', AuditLog::withRestricted()->where('id', '>', $this->lastId)->sole()->document_type);
    }

    public function test_a_failed_record_undoes_the_action(): void
    {
        $fund = $this->fund();
        $expense = $this->make(Expense::class, $this->entry('expense', ['status' => 'approved']));
        $transfer = $this->transfer();
        $request = $this->make(PettyCashRequest::class, ['user_id' => self::COMPANY, 'categorie_id' => $this->category()->id, 'requested_amount' => 30, 'request_date' => now(), 'status' => 0]);
        $journal = $this->make(JournalEntry::class, ['journal_date' => now(), 'entry_type' => 'manual', 'reference_type' => 'Manual Journal', 'description' => 'Audit',
            'total_debit' => 0, 'total_credit' => 0, 'status' => 'posted']);
        $books = fn () => [DB::table('journal_entries')->count(), DB::table('bank_transactions')->count(), DB::table('petty_cash_expenses')->count(),
            DB::table('bank_accounts')->where('created_by', self::COMPANY)->pluck('current_balance')->all(),
            DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->pluck('current_balance')->all()];
        $before = $books();
        $stopped = 0;
        AuditLog::creating(function () use (&$stopped) {
            $stopped++;
            throw new \RuntimeException('Audit stopped on purpose');
        });

        $this->post(route('account.expenses.post', $expense));
        $this->post(route('account.bank-transfers.process', $transfer));
        $this->put(route(self::PETTY.'petty-cash-requests.update-status', $request), ['status' => '1', 'approved_amount' => 30]);
        $this->post(route('account.journal-entries.reverse', $journal), ['reason' => 'Audit']);
        $this->post(route('account.journal-entries.store'), $this->journalRequest(5));

        $this->assertGreaterThanOrEqual(5, $stopped);
        $this->assertSame($before, $books());
        $this->assertSame(['approved', 'pending', '0', 'posted'], [$expense->fresh()->status, $transfer->fresh()->status, (string) $request->fresh()->status, $journal->fresh()->status]);
        $this->assertEquals(500, $fund->fresh()->closing_balance);
    }
}
