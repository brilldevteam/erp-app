<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\UserActiveModule;
use App\Models\ZohoMigrationBatch;
use App\Models\ZohoMigrationStage;
use App\Services\ZohoMigration\ZohoPettyCashService;
use App\Services\ZohoMigration\ZohoStageCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/** The Zoho migration's Petty cash step shows the petty cash ledger in the Petty Cash menu without posting anything. */
class ZohoPettyCashStepTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private ZohoMigrationBatch $batch;
    /** @var array<string, ChartOfAccount> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = User::factory()->create(['type' => 'company', 'created_by' => null]);
        foreach (['Account', 'PettyCashManagement'] as $module) {
            UserActiveModule::create(['user_id' => $this->company->id, 'module' => $module]);
        }
        $typeId = DB::table('account_types')->value('id');
        // The petty cash account is deliberately not 1005, as with a client whose Zoho codes differ.
        foreach ([
            'bank' => ['1010', 'Main Bank', 'debit'],
            'petty' => ['1015', 'Petty Cash - Office', 'debit'],
            'fuel' => ['5010', 'Fuel', 'debit'],
            'meals' => ['5020', 'Staff Meals', 'debit'],
            'payable' => ['2010', 'Accounts Payable', 'credit'],
        ] as $key => [$code, $name, $balance]) {
            $this->accounts[$key] = ChartOfAccount::create(['account_code' => $code, 'account_name' => $name, 'account_type_id' => $typeId, 'normal_balance' => $balance, 'current_balance' => 0, 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        }
        foreach (['bank' => 'checking', 'petty' => 'cash'] as $key => $type) {
            BankAccount::create(['account_name' => $this->accounts[$key]->account_name, 'account_number' => null, 'bank_name' => 'Bank', 'account_type' => $type, 'gl_account_id' => $this->accounts[$key]->id, 'currency_code' => 'QAR', 'opening_balance' => 0, 'current_balance' => 0, 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        }

        $this->batch = ZohoMigrationBatch::create([
            'tenant_id' => $this->company->id, 'created_by' => $this->company->id, 'name' => 'Petty cash test', 'status' => 'active',
            'workflow_mode' => 'standalone', 'accounting_mode' => 'rebuild', 'base_currency' => 'QAR', 'source_date_format' => 'dd/MM/yyyy',
            'inventory_cutover_at' => now(), 'duplicate_strategy' => 'block', 'ai_enabled' => false,
        ]);
        ZohoMigrationStage::create(['batch_id' => $this->batch->id, 'tenant_id' => $this->company->id, 'stage_key' => 'petty_cash', 'position' => 23, 'status' => 'not_started']);

        // The ledger the earlier steps posted: two top-ups, a split spend, a plain spend, a vendor bill paid from
        // petty cash, and money returned to the bank. In 1,300, out 480, balance 820.
        $this->journal('2026-01-01', 'Top up from bank', [['petty', 1000, 0], ['bank', 0, 1000]]);
        $this->journal('2026-01-05', 'Fuel and lunch', [['fuel', 100, 0], ['meals', 50, 0], ['petty', 0, 150]]);
        $this->journal('2026-01-06', 'Fuel', [['fuel', 30, 0], ['petty', 0, 30]]);
        $this->journal('2026-01-08', 'Vendor paid in cash', [['payable', 100, 0], ['petty', 0, 100]]);
        $this->journal('2026-01-10', 'Cash back to bank', [['bank', 200, 0], ['petty', 0, 200]]);
        $this->journal('2026-01-11', 'Second top up', [['petty', 300, 0], ['bank', 0, 300]]);
        // A draft journal is not in the books and must be ignored.
        $this->journal('2026-01-12', 'Draft', [['fuel', 999, 0], ['petty', 0, 999]], 'draft');
    }

    private function journal(string $date, string $description, array $lines, string $status = 'posted'): void
    {
        static $number = 0;
        $total = array_sum(array_column($lines, 1));
        $entry = JournalEntry::create([
            'journal_number' => 'ZT-'.$this->company->id.'-'.(++$number), 'journal_date' => $date, 'entry_type' => 'automatic',
            'reference_type' => 'zoho_test', 'description' => $description, 'total_debit' => $total, 'total_credit' => $total,
            'status' => $status, 'creator_id' => $this->company->id, 'created_by' => $this->company->id,
        ]);
        foreach ($lines as [$key, $debit, $credit]) {
            JournalEntryItem::create(['journal_entry_id' => $entry->id, 'account_id' => $this->accounts[$key]->id, 'description' => $description, 'debit_amount' => $debit, 'credit_amount' => $credit, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        }
    }

    private function service(): ZohoPettyCashService
    {
        return app(ZohoPettyCashService::class);
    }

    /** The categories the client would confirm: the suggested name and account for every source. */
    private function suggestedCategories(): array
    {
        $overview = $this->service()->overview($this->batch, $this->accounts['petty']->id);

        return array_map(fn (array $source) => ['source_key' => $source['source_key'], 'name' => $source['default_name'], 'account_id' => $source['account_id']], $overview['analysis']['sources']);
    }

    public function test_catalog_puts_petty_cash_as_step_21_right_after_bank_transfers(): void
    {
        $stages = (new ZohoStageCatalog())->all();

        $this->assertCount(24, $stages);
        $this->assertSame(['income_expenses', 'bank_activity', 'petty_cash', 'inventory_cutover', 'accounting', 'reconciliation'], array_column(array_slice($stages, 18, 6), 'key'));
        $this->assertSame(21, $stages[20]['position']);
        $this->assertSame('Bank transfers', $stages[19]['title']);
        $this->assertTrue($stages[20]['ledger_review']);
    }

    public function test_overview_reads_the_posted_ledger_of_the_chosen_account(): void
    {
        $overview = $this->service()->overview($this->batch, $this->accounts['petty']->id);
        $analysis = $overview['analysis'];

        $this->assertTrue($overview['module_active']);
        $this->assertTrue(collect($overview['accounts'])->firstWhere('id', $this->accounts['petty']->id)['suggested']);
        $this->assertSame([1300.0, 480.0, 820.0], [$analysis['money_in'], $analysis['money_out'], $analysis['balance']]);
        $this->assertSame(2, $analysis['top_ups']);
        $this->assertSame(5, $analysis['spends']); // fuel + meals split, fuel, payable, returned
        $sources = collect($analysis['sources'])->keyBy('account_id');
        $this->assertSame(['spend', 130.0, 'Fuel'], [$sources[$this->accounts['fuel']->id]['kind'], $sources[$this->accounts['fuel']->id]['amount'], $sources[$this->accounts['fuel']->id]['default_name']]);
        $this->assertSame(['returned', 'Returned to Main Bank'], [$sources[$this->accounts['bank']->id]['kind'], $sources[$this->accounts['bank']->id]['default_name']]);
        // Every account the money went to can be chosen for its category, even outside the usual expense ranges.
        $this->assertContains($this->accounts['payable']->id, array_column($overview['expense_accounts'], 'id'));
    }

    public function test_import_fills_the_petty_cash_menu_to_match_the_ledger_and_posts_nothing(): void
    {
        $journals = JournalEntry::where('created_by', $this->company->id)->count();
        $items = JournalEntryItem::where('account_id', $this->accounts['petty']->id)->count();
        $holder = User::factory()->create(['type' => 'staff', 'created_by' => $this->company->id]);

        $categories = $this->suggestedCategories();
        // The client merges fuel and meals into one "Travel & food" category on the fuel account.
        foreach ($categories as &$category) {
            if (in_array($category['account_id'], [$this->accounts['fuel']->id, $this->accounts['meals']->id], true)) {
                $category['name'] = 'Travel & food';
                $category['account_id'] = $this->accounts['fuel']->id;
            }
        }
        unset($category);

        $summary = $this->service()->import($this->batch, $this->accounts['petty']->id, $holder->id, $categories, $this->company->id);

        $this->assertSame([2, 5, 3], [$summary['funds'], $summary['requests'], $summary['categories_created']]);
        $funds = PettyCash::where('created_by', $this->company->id)->orderBy('id')->get();
        $this->assertSame([1000.0, 300.0], $funds->pluck('added_amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEqualsWithDelta(480, $funds->sum('total_expense'), 0.001);
        $this->assertEqualsWithDelta(820, (float) $funds->last()->closing_balance, 0.001);
        $this->assertSame(BankAccount::where('gl_account_id', $this->accounts['bank']->id)->value('id'), $funds->first()->bank_account_id);

        $requests = PettyCashRequest::where('created_by', $this->company->id)->orderBy('id')->get();
        $this->assertCount(5, $requests);
        $this->assertSame(['1'], $requests->pluck('status')->map(fn ($v) => (string) $v)->unique()->values()->all());
        $this->assertSame([$holder->id], $requests->pluck('user_id')->unique()->values()->all());
        $this->assertSame('2026-01-05', $requests->first()->request_date->format('Y-m-d'));
        $this->assertSame(5, PettyCashExpense::whereIn('request_id', $requests->pluck('id'))->count());
        $travel = PettyCashCategory::where('created_by', $this->company->id)->where('name', 'Travel & food')->firstOrFail();
        $this->assertSame($this->accounts['fuel']->id, (int) $travel->account_id);
        $this->assertEqualsWithDelta(180, $requests->where('categorie_id', $travel->id)->sum('approved_amount'), 0.001);

        // Nothing was posted: same journals, same lines on the petty cash account.
        $this->assertSame($journals, JournalEntry::where('created_by', $this->company->id)->count());
        $this->assertSame($items, JournalEntryItem::where('account_id', $this->accounts['petty']->id)->count());

        $stage = $this->batch->stages()->where('stage_key', 'petty_cash')->first();
        $this->assertSame('completed', $stage->status);
        $this->assertEqualsWithDelta(820, $stage->summary['balance'], 0.001);

        // New approvals in the Petty Cash menu now credit this account, not 1005.
        $this->actingAs($this->company);
        $this->assertSame($this->accounts['petty']->id, app(JournalService::class)->pettyCashLedgerAccount()->id);
    }

    public function test_import_is_refused_until_every_category_has_a_name_and_an_account(): void
    {
        $categories = $this->suggestedCategories();
        $categories[0]['account_id'] = null;

        try {
            $this->service()->import($this->batch, $this->accounts['petty']->id, null, $categories, $this->company->id);
            $this->fail('The import should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Choose the account', implode(' ', $exception->errors()['categories']));
        }
        $this->assertSame(0, PettyCash::where('created_by', $this->company->id)->count());
    }

    public function test_one_name_with_two_accounts_is_refused(): void
    {
        $categories = $this->suggestedCategories();
        $categories[0]['name'] = 'Same';
        $categories[1]['name'] = 'Same';
        $categories[1]['account_id'] = $categories[0]['account_id'] === $this->accounts['fuel']->id ? $this->accounts['meals']->id : $this->accounts['fuel']->id;

        $this->expectException(ValidationException::class);
        $this->service()->import($this->batch, $this->accounts['petty']->id, null, $categories, $this->company->id);
    }

    public function test_company_with_petty_cash_records_cannot_import_again_but_can_keep_them(): void
    {
        PettyCash::create(['pettycash_number' => 'PC-OLD', 'date' => '2026-01-01', 'opening_balance' => 0, 'added_amount' => 10, 'total_balance' => 10, 'total_expense' => 0, 'closing_balance' => 10, 'status' => 1, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);

        try {
            $this->service()->import($this->batch, $this->accounts['petty']->id, null, $this->suggestedCategories(), $this->company->id);
            $this->fail('The import should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('already has records', implode(' ', $exception->errors()['stage']));
        }
        $this->assertSame(1, PettyCash::where('created_by', $this->company->id)->count());

        $summary = $this->service()->complete($this->batch, 'existing', $this->company->id);
        $this->assertTrue($summary['existing_records_used']);
        $this->assertSame('completed', $this->batch->stages()->where('stage_key', 'petty_cash')->value('status'));
    }

    public function test_no_petty_cash_completes_the_step_without_records(): void
    {
        $this->service()->complete($this->batch, 'none', $this->company->id);

        $this->assertSame('completed', $this->batch->stages()->where('stage_key', 'petty_cash')->value('status'));
        $this->assertSame(0, PettyCash::where('created_by', $this->company->id)->count());
        $this->assertSame(0, PettyCashRequest::where('created_by', $this->company->id)->count());
    }

    public function test_spending_before_the_first_top_up_goes_into_an_opening_fund(): void
    {
        $this->journal('2025-12-31', 'Spent from opening cash', [['fuel', 20, 0], ['petty', 0, 20]]);

        $summary = $this->service()->import($this->batch, $this->accounts['petty']->id, null, $this->suggestedCategories(), $this->company->id);

        $this->assertSame(3, $summary['funds']);
        $opening = PettyCash::where('created_by', $this->company->id)->orderBy('id')->first();
        $this->assertSame('2025-12-31', substr((string) $opening->date, 0, 10));
        $this->assertEqualsWithDelta(-20, (float) $opening->closing_balance, 0.001);
        $this->assertEqualsWithDelta(800, (float) PettyCash::where('created_by', $this->company->id)->orderByDesc('date')->orderByDesc('id')->value('closing_balance'), 0.001);
    }

    public function test_manual_journals_on_the_petty_cash_account_are_added_with_the_earlier_choices(): void
    {
        $categories = $this->suggestedCategories();
        foreach ($categories as &$category) {
            if ($category['account_id'] === $this->accounts['fuel']->id) {
                $category['name'] = 'Car fuel';
            }
        }
        unset($category);
        $this->service()->import($this->batch, $this->accounts['petty']->id, null, $categories, $this->company->id);
        $this->assertNull($this->service()->refreshAfterJournals($this->batch, $this->company->id), 'Nothing changed yet.');

        // Step 23 posts journals: one more fuel spend (dated before the second top-up) and a new kind of spending.
        $typeId = DB::table('account_types')->value('id');
        $this->accounts['office'] = ChartOfAccount::create(['account_code' => '5030', 'account_name' => 'Office Supplies', 'account_type_id' => $typeId, 'normal_balance' => 'debit', 'current_balance' => 0, 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $this->journal('2026-01-09', 'Manual journal fuel', [['fuel', 40, 0], ['petty', 0, 40]]);
        $this->journal('2026-01-20', 'Manual journal pens', [['office', 15.5, 0], ['petty', 0, 15.5]]);

        $summary = $this->service()->refreshAfterJournals($this->batch, $this->company->id);

        $this->assertSame(2, $summary['added_by_manual_journals']);
        $this->assertEqualsWithDelta(764.5, $summary['balance'], 0.001);
        $this->assertEqualsWithDelta(535.5, PettyCash::where('created_by', $this->company->id)->sum('total_expense'), 0.001);
        $this->assertEqualsWithDelta(764.5, (float) PettyCash::where('created_by', $this->company->id)->orderByDesc('date')->orderByDesc('id')->value('closing_balance'), 0.001);
        $this->assertSame(7, PettyCashRequest::where('created_by', $this->company->id)->count());
        // The client's renamed category is kept, and the new spending gets a category named after its account.
        $fuel = PettyCashCategory::where('created_by', $this->company->id)->where('name', 'Car fuel')->firstOrFail();
        $this->assertEqualsWithDelta(170, PettyCashRequest::where('categorie_id', $fuel->id)->sum('approved_amount'), 0.001);
        $this->assertSame($this->accounts['office']->id, (int) PettyCashCategory::where('created_by', $this->company->id)->where('name', 'Office Supplies')->value('account_id'));
        $this->assertSame(1, PettyCashCategory::where('created_by', $this->company->id)->where('name', 'Car fuel')->count());
        $this->assertSame(8, $this->batch->stages()->where('stage_key', 'petty_cash')->value('accepted_count'));
    }

    public function test_manual_journals_are_refused_when_the_menu_has_hand_entered_petty_cash(): void
    {
        $this->service()->import($this->batch, $this->accounts['petty']->id, null, $this->suggestedCategories(), $this->company->id);
        PettyCash::create(['pettycash_number' => 'PC-2026-01-001', 'date' => '2026-01-15', 'opening_balance' => 820, 'added_amount' => 50, 'total_balance' => 870, 'total_expense' => 0, 'closing_balance' => 870, 'status' => 1, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $this->journal('2026-01-20', 'Manual journal fuel', [['fuel', 10, 0], ['petty', 0, 10]]);

        $this->expectException(\RuntimeException::class);
        $this->service()->refreshAfterJournals($this->batch, $this->company->id);
    }

    public function test_refresh_does_nothing_when_the_step_kept_existing_records_or_had_no_petty_cash(): void
    {
        $this->service()->complete($this->batch, 'none', $this->company->id);
        $this->journal('2026-01-20', 'Manual journal fuel', [['fuel', 10, 0], ['petty', 0, 10]]);

        $this->assertNull($this->service()->refreshAfterJournals($this->batch, $this->company->id));
        $this->assertSame(0, PettyCash::where('created_by', $this->company->id)->count());
    }

    public function test_companies_without_a_chosen_account_still_post_to_1005(): void
    {
        $company = User::findOrFail(950);
        $this->actingAs($company);

        $this->assertSame('1005', app(JournalService::class)->pettyCashLedgerAccount()->account_code);
    }

    public function test_step_endpoints_answer_for_the_company(): void
    {
        $this->company->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'view-zoho-migrations', 'guard_name' => 'web']));
        $this->company->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'execute-zoho-migrations', 'guard_name' => 'web']));
        $this->actingAs($this->company)->withSession([
            \App\Services\AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);

        $this->getJson(route('zoho-migrations.petty-cash.show', [$this->batch->id, 'account_id' => $this->accounts['petty']->id]))
            ->assertOk()->assertJsonPath('analysis.balance', 820);
        $this->postJson(route('zoho-migrations.petty-cash.import', $this->batch->id), [
            'account_id' => $this->accounts['petty']->id, 'categories' => $this->suggestedCategories(),
        ])->assertStatus(422)->assertJsonValidationErrors('accuracy_confirmed');
        $this->postJson(route('zoho-migrations.petty-cash.import', $this->batch->id), [
            'account_id' => $this->accounts['petty']->id, 'categories' => $this->suggestedCategories(), 'accuracy_confirmed' => true,
        ])->assertOk()->assertJsonPath('requests', 5);
    }

    // ---- Option 2: the petty cash sheet, for clients whose old system had its own petty cash section ----

    private function sheet(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'petty-sheet-').'.csv';
        $handle = fopen($path, 'w');
        fputcsv($handle, \App\Services\ZohoMigration\ZohoPettyCashTemplateService::HEADERS);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return $path;
    }

    private function sheetService(): \App\Services\ZohoMigration\ZohoPettyCashTemplateService
    {
        return app(\App\Services\ZohoMigration\ZohoPettyCashTemplateService::class);
    }

    /** A sheet whose approved amounts equal the ledger set up above (in 1,300, out 480). */
    private function matchingSheet(User $person): string
    {
        return $this->sheet([
            ['top_up', 'PC-1', '2026-01-01', '', '', '', '1000', '', '', 'Opening float', ''],
            ['request', 'REQ-7', '2026-01-05', $person->email, 'Fuel', '5010', '150', 'approved', '', 'Fuel and lunch', ''],
            ['request', 'REQ-8', '2026-01-06', $person->name, 'Fuel', '', '30', 'approved', '', 'Fuel', ''],
            ['reimbursement', 'RB-1', '2026-01-08', $person->name, 'Supplier cash', '', '100', 'approved', '', 'Paid vendor', ''],
            ['request', 'REQ-9', '2026-01-10', '', 'Returned to bank', '1010', '200', 'approved', '', 'Back to bank', ''],
            ['top_up', 'PC-2', '2026-01-11', '', '', '', '300', 'approved', '', 'Second float', ''],
            ['request', 'REQ-10', '2026-01-12', $person->name, 'Staff meals', '5020', '45', 'pending', '', 'Lunch', ''],
            ['request', 'REQ-11', '2026-01-13', $person->name, 'Staff meals', '5020', '60', 'rejected', '', 'Dinner', 'No receipt'],
        ]);
    }

    public function test_sheet_preview_lists_every_row_problem(): void
    {
        $path = $this->sheet([
            ['request', '', '05/01/2026', 'Nobody Here', 'Fuel', '', '10', '', '', '', ''],
            ['request', '', '2026-01-05', '', '', '', '10', '', '', '', ''],
            ['refund', '', '2026-01-05', '', 'Fuel', '', '-5', 'maybe', '', '', ''],
            ['top_up', '', '2026-01-05', '', '', '', '100', 'pending', '', '', ''],
            ['request', 'A1', '2026-01-05', '', 'Fuel', '9999', '10', '', '', '', ''],
            ['request', 'A1', '2026-01-06', '', 'Fuel', '', '10', '', '', '', ''],
        ]);

        $preview = $this->sheetService()->preview($this->batch, $path, $this->accounts['petty']->id);
        $messages = collect($preview['errors'])->map(fn ($error) => "{$error['row']}: {$error['message']}")->implode(' | ');

        $this->assertStringContainsString('2: date "05/01/2026" must be a date like 2026-01-05', $messages);
        $this->assertStringContainsString('2: person "Nobody Here" is not a user in Wazely', $messages);
        $this->assertStringContainsString('3: category is required', $messages);
        $this->assertStringContainsString('4: type "refund"', $messages);
        $this->assertStringContainsString('4: amount must be a number more than zero', $messages);
        $this->assertStringContainsString('4: status "maybe"', $messages);
        $this->assertStringContainsString('5: a top-up is always approved', $messages);
        $this->assertStringContainsString('6: category_account_code "9999"', $messages);
        $this->assertStringContainsString('7: number "A1" is used twice', $messages);
    }

    public function test_sheet_import_keeps_people_numbers_statuses_and_reimbursements_and_posts_nothing(): void
    {
        $person = User::factory()->create(['type' => 'staff', 'created_by' => $this->company->id, 'name' => 'Sara Cashier']);
        $path = $this->matchingSheet($person);
        $journals = JournalEntry::where('created_by', $this->company->id)->count();

        $preview = $this->sheetService()->preview($this->batch, $path, $this->accounts['petty']->id);
        $this->assertSame([], $preview['errors']);
        $this->assertTrue($preview['ledger']['matches']);
        $categories = collect($preview['categories'])->map(fn ($category) => ['name' => $category['name'], 'account_id' => $category['account_id'] ?? $this->accounts['payable']->id])->all();

        $summary = $this->sheetService()->import($this->batch, $path, $this->accounts['petty']->id, $categories, $this->company->id);

        $this->assertSame([2, 5, 1, 1, 1], [$summary['funds'], $summary['requests'], $summary['reimbursements'], $summary['pending'], $summary['rejected']]);
        $this->assertTrue($summary['ledger_check']['matches']);
        $this->assertSame($journals, JournalEntry::where('created_by', $this->company->id)->count());

        $request = PettyCashRequest::where('created_by', $this->company->id)->where('request_number', 'REQ-7')->firstOrFail();
        $this->assertSame([$person->id, '1', '2026-01-05'], [$request->user_id, (string) $request->status, $request->request_date->format('Y-m-d')]);
        $this->assertSame($this->accounts['fuel']->id, (int) PettyCashCategory::find($request->categorie_id)->account_id);
        $pending = PettyCashRequest::where('created_by', $this->company->id)->where('request_number', 'REQ-10')->firstOrFail();
        $this->assertSame('0', (string) $pending->status);
        $this->assertFalse(PettyCashExpense::where('request_id', $pending->id)->exists());
        $rejected = PettyCashRequest::where('created_by', $this->company->id)->where('request_number', 'REQ-11')->firstOrFail();
        $this->assertSame(['2', 'No receipt'], [(string) $rejected->status, $rejected->rejection_reason]);

        $reimbursement = \Workdo\PettyCashManagement\Models\PettyCashReimbursement::where('created_by', $this->company->id)->firstOrFail();
        $this->assertSame(['RB-1', '1'], [$reimbursement->reimbursement_number, (string) $reimbursement->status]);
        $this->assertSame('reimbursement', PettyCashExpense::where('reimbursement_id', $reimbursement->id)->value('type'));

        $this->assertSame(['PC-1', 'PC-2'], PettyCash::where('created_by', $this->company->id)->orderBy('id')->pluck('pettycash_number')->all());
        $this->assertEqualsWithDelta(820, (float) PettyCash::where('created_by', $this->company->id)->orderByDesc('date')->orderByDesc('id')->value('closing_balance'), 0.001);
        $this->assertSame('completed', $this->batch->stages()->where('stage_key', 'petty_cash')->value('status'));

        $this->actingAs($this->company);
        $this->assertSame($this->accounts['petty']->id, app(JournalService::class)->pettyCashLedgerAccount()->id);
    }

    public function test_sheet_that_differs_from_the_books_waits_for_manual_journals_then_is_rechecked(): void
    {
        $person = User::factory()->create(['type' => 'staff', 'created_by' => $this->company->id]);
        // 55 more spending than the books show so far: it arrives with the Manual journals step.
        $path = $this->sheet([
            ['top_up', '', '2026-01-01', '', '', '', '1300', '', '', '', ''],
            ['request', '', '2026-01-05', $person->email, 'Fuel', '5010', '535', 'approved', '', '', ''],
        ]);
        $this->batch->update(['workflow_mode' => 'standalone']);

        $summary = $this->sheetService()->import($this->batch, $path, $this->accounts['petty']->id, [], $this->company->id);
        $this->assertFalse($summary['ledger_check']['matches']);
        $this->assertTrue($summary['ledger_check']['journals_pending']);

        // Step 23 brings the missing 55; the petty cash step is checked again and now matches.
        $this->journal('2026-01-14', 'Manual journal fuel', [['fuel', 55, 0], ['petty', 0, 55]]);
        $rechecked = $this->service()->refreshAfterJournals($this->batch, $this->company->id);

        $this->assertTrue($rechecked['ledger_check']['matches']);
        $this->assertSame(1, PettyCashRequest::where('created_by', $this->company->id)->count(), 'The sheet records are kept as they are.');
    }

    public function test_sheet_that_differs_after_manual_journals_are_imported_is_refused(): void
    {
        ZohoMigrationStage::create(['batch_id' => $this->batch->id, 'tenant_id' => $this->company->id, 'stage_key' => 'accounting', 'position' => 23, 'status' => 'completed']);
        $path = $this->sheet([['top_up', '', '2026-01-01', '', '', '', '999', '', '', '', '']]);

        try {
            $this->sheetService()->import($this->batch, $path, $this->accounts['petty']->id, [], $this->company->id);
            $this->fail('The import should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('do not match the petty cash account', implode(' ', $exception->errors()['file']));
        }
        $this->assertSame(0, PettyCash::where('created_by', $this->company->id)->count());
    }

    public function test_sheet_category_without_an_account_is_refused(): void
    {
        $path = $this->sheet([
            ['top_up', '', '2026-01-01', '', '', '', '1300', '', '', '', ''],
            ['request', '', '2026-01-05', '', 'Mystery', '', '480', 'approved', '', '', ''],
        ]);

        $this->expectException(ValidationException::class);
        $this->sheetService()->import($this->batch, $path, $this->accounts['petty']->id, [], $this->company->id);
    }

    public function test_sheet_endpoints_give_the_template_and_check_an_upload(): void
    {
        $this->company->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'view-zoho-migrations', 'guard_name' => 'web']));
        $this->company->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'upload-zoho-migration-files', 'guard_name' => 'web']));
        $this->actingAs($this->company)->withSession([
            \App\Services\AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);

        $this->get(route('zoho-migrations.petty-cash.template', [$this->batch->id, 'format' => 'xlsx']))->assertOk();
        $person = User::factory()->create(['type' => 'staff', 'created_by' => $this->company->id]);
        $upload = new \Illuminate\Http\UploadedFile($this->matchingSheet($person), 'petty.csv', 'text/csv', null, true);
        $this->post(route('zoho-migrations.petty-cash.sheet', $this->batch->id), ['file' => $upload, 'dry_run' => '1', 'account_id' => $this->accounts['petty']->id], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('rows', 8)->assertJsonPath('ledger.matches', true);
    }
}
