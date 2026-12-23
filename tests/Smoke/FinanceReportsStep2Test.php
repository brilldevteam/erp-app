<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Workdo\Account\Services\BankReconciliationService;
use Workdo\DoubleEntry\Services\FinanceReports\DrillDown;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * Finance reports, step 2: every clickable figure opens detail that adds up to it, the management and
 * payable reports tie to the books, bank reconciliation and asset disposal follow their rules, and
 * nothing in this step posts to the ledger.
 */
class FinanceReportsStep2Test extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const BANK = 1572;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions = []): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Step 2 Staff', 'email' => 'step2-'.uniqid().'@import.local', 'password' => Hash::make(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        if ($permissions) {
            $user->givePermissionTo($permissions);
        }

        return $user;
    }

    private function report(string $key, array $filters = []): array
    {
        $filters += ['from_date' => '2026-01-01', 'to_date' => '2026-12-31', 'as_of_date' => '2026-12-15'];

        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $filters))->assertOk()->json();
    }

    /** Opens the detail of every clickable figure of the report and compares the totals. */
    private function checkDrills(string $key, array $data): int
    {
        $figures = [];
        foreach ($data['rows'] as $index => $row) {
            foreach ($row['_drill'] ?? [] as $column => $drill) {
                if ($drill) {
                    $figures[] = [$row[$column] ?? null, $drill, "$key row $index $column"];
                }
            }
        }
        foreach ($data['summary'] as $item) {
            if (!empty($item['_drill'])) {
                $figures[] = [$item['value'], $item['_drill'], "$key summary {$item['label']}"];
            }
        }

        $service = app(DrillDown::class);
        $totals = [];
        foreach ($figures as [$value, $drill, $where]) {
            $totals[json_encode($drill)] ??= $drill['kind'] === 'ledger'
                ? $service->ledgerLines(array_map('intval', explode(',', $drill['accounts'])), $drill['from'], $drill['to'], $drill['sign'], $drill['side'], 1, $drill['cost_centre'] ?? null)['total']
                : $service->documentList($drill['kind'], $drill)['total'];
            $this->assertIsNumeric($value, $where);
            $this->assertEqualsWithDelta($value, $totals[json_encode($drill)], 0.011, $where.' '.json_encode($drill));
        }

        return count($figures);
    }

    public function test_every_clickable_figure_opens_detail_that_adds_up_to_it(): void
    {
        foreach ([self::COMPANY, self::OTHER_COMPANY] as $company) {
            $this->signIn(User::findOrFail($company));
            $checked = 0;
            foreach ($this->getJson(route('double-entry.reports.finance.catalogue'))->assertOk()->json('reports') as $item) {
                foreach ([[], ['from_date' => '2025-04-01', 'to_date' => '2025-06-30', 'as_of_date' => '2025-06-30']] as $filters) {
                    $checked += $this->checkDrills($item['key'], $this->report($item['key'], $filters));
                }
            }
            $this->assertGreaterThan(100, $checked, "company $company");
        }
    }

    public function test_drill_down_pages_add_up_and_lead_to_the_source_document(): void
    {
        $instruction = ['kind' => 'ledger', 'accounts' => (string) self::BANK, 'from' => null, 'to' => '2026-12-31', 'sign' => 1, 'side' => 'net'];
        $sum = 0.0;
        $page = 1;
        do {
            $data = $this->getJson(route('double-entry.reports.drill', array_filter($instruction) + ['page' => $page]))->assertOk()->json();
            $sum += array_sum(array_column($data['rows'], 'amount'));
        } while (++$page <= $data['last_page']);
        $this->assertGreaterThan(5, $page);
        $this->assertEqualsWithDelta($data['total'], $data['opening'] + $sum, 0.01);

        $journal = DB::table('journal_entries')->where('created_by', self::COMPANY)->where('reference_type', 'like', 'Zoho Invoice %')->orderByDesc('id')->first();
        $detail = $this->getJson(route('double-entry.reports.drill.journal', $journal->id))->assertOk()->json();
        $this->assertEqualsWithDelta($detail['total_debit'], $detail['total_credit'], 0.01);
        $this->assertStringContainsString('/sales-invoices/', $detail['source']['url']);
        $this->get($detail['source']['url'])->assertOk();

        $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => '1 OR 1=1', 'to' => '2026-12-31']))->assertStatus(422);
        $this->getJson(route('double-entry.reports.drill', ['kind' => 'users']))->assertStatus(422);
        $this->getJson(route('double-entry.reports.drill', ['kind' => 'customer_payments']))->assertStatus(422);
    }

    public function test_detail_of_another_company_and_without_permission_stays_closed(): void
    {
        $journal = DB::table('journal_entries')->where('created_by', self::COMPANY)->value('id');

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $this->getJson(route('double-entry.reports.drill.journal', $journal))->assertNotFound();
        $data = $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => (string) self::BANK, 'to' => '2026-12-31']))->assertOk()->json();
        $this->assertSame(0, $data['count']);
        $this->assertEquals(0, $data['total']);
        $vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $this->assertSame(0, $this->getJson(route('double-entry.reports.drill', ['kind' => 'purchase_bills', 'party' => $vendor]))->assertOk()->json('count'));

        $this->signIn($this->staff());
        $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => (string) self::BANK, 'to' => '2026-12-31']))->assertForbidden();
        $this->getJson(route('double-entry.reports.drill.journal', $journal))->assertForbidden();
        $this->getJson(route('double-entry.reports.journal-entry'))->assertForbidden();
        $this->getJson(route('double-entry.reports.journal-entry.options'))->assertForbidden();
        $this->get(route('double-entry.reports.journal-entry.print'))->assertForbidden();

        // A report manager without invoice permission sees the document number but gets no link.
        $this->signIn($this->staff(['manage-double-entry-reports']));
        $zoho = DB::table('journal_entries')->where('created_by', self::COMPANY)->where('reference_type', 'like', 'Zoho Invoice %')->value('id');
        $this->assertNull($this->getJson(route('double-entry.reports.drill.journal', $zoho))->assertOk()->json('source.url'));
    }

    public function test_management_summary_ties_to_the_income_statement(): void
    {
        $filters = ['from_date' => '2025-01-01', 'to_date' => '2025-12-31'];
        $summary = collect($this->report('management-summary', $filters)['rows'])->keyBy('metric');
        $ledger = app(LedgerHelper::class);
        $movements = $ledger->movements('2025-01-01', '2025-12-31');
        $group = fn (string $name) => array_sum(array_intersect_key($movements, array_flip($ledger->idsWhere(fn ($account) => $ledger->incomeGroup($account) === $name))));

        $this->assertEqualsWithDelta(-$group('revenue'), $summary[__('Revenue')]['current'], 0.01);
        $this->assertEqualsWithDelta(-$group('revenue') - $group('cost_of_sales'), $summary[__('Gross Margin')]['current'], 0.01);
        $this->assertEqualsWithDelta(
            $summary[__('Operating Profit')]['current'] + $summary[__('Add back depreciation')]['current'],
            $summary[__('EBITDA')]['current'],
            0.01
        );
        $this->assertGreaterThan(0, $summary[__('Staff Cost')]['current']);
        $this->assertGreaterThan(0, $summary[__('DSO (days)')]['current']);
        $this->assertEqualsWithDelta($ledger->balancesAsOf('2025-12-31')[$ledger->accountByCode('1100')['id']], $summary[__('Receivables at Period End')]['current'], 0.01);
    }

    public function test_supplier_aging_splits_bills_at_120_days_and_the_payment_run_lists_every_open_bill(): void
    {
        $vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->first();
        $template = (array) $vendor;
        unset($template['id']);
        foreach ([0, 30, 60, 90, 91, 120, 121] as $days) {
            DB::table('purchase_invoices')->insert(array_merge($template, [
                'invoice_number' => "STEP2-$days", 'invoice_date' => '2026-01-01', 'due_date' => now()->parse('2026-12-15')->subDays($days)->toDateString(),
                'status' => 'posted', 'total_amount' => 10 + $days, 'balance_amount' => 10 + $days, 'base_amount' => 10 + $days, 'exchange_rate' => 1, 'paid_amount' => 0,
            ]));
        }
        $data = $this->report('ap-aging');
        $row = collect($data['rows'])->firstWhere('_drill.total.party', $vendor->vendor_id);
        $this->assertEqualsWithDelta(40, $row['1_30_days'], 0.01);
        $this->assertEqualsWithDelta(70, $row['31_60_days'], 0.01);
        $this->assertEqualsWithDelta(100, $row['61_90_days'], 0.01);
        $this->assertEqualsWithDelta(101 + 130, $row['91_120_days'], 0.01);
        $this->assertEqualsWithDelta(131, $row['over_120_days'], 0.01);
        $this->checkDrills('ap-aging', $data);

        // The older Bill Aging page uses the same buckets.
        $page = $this->getJson(route('account.reports.bill-aging', ['as_of_date' => '2026-12-15']))->assertOk()->json();
        $this->assertEqualsWithDelta(collect($data['rows'])->firstWhere('_style', 'total')['over_120_days'], data_get($page, 'aging_summary.over_120_days'), 0.01);

        $run = $this->report('payment-run');
        $text = json_encode($run['rows']);
        foreach ([0, 121] as $days) {
            $this->assertStringContainsString("STEP2-$days", $text);
        }
        $this->checkDrills('payment-run', $run);
    }

    public function test_bank_reconciliation_rules(): void
    {
        $journals = DB::table('journal_entries')->count();
        $service = app(BankReconciliationService::class);
        $start = '2026-01-01';
        $first = '2026-03-31';

        // One account once, although two bank records use it.
        $this->assertCount(2, $service->accounts()[self::BANK]['banks']);
        $this->get(route('account.bank-reconciliations.index'))->assertOk();
        $this->get(route('account.bank-reconciliations.create', ['account' => self::BANK]))->assertOk();

        $prepared = $this->getJson(route('account.bank-reconciliations.items', ['gl_account_id' => self::BANK, 'start_date' => $start, 'statement_date' => $first]))->assertOk()->json();
        $items = collect($prepared['items']);
        $in = $items->where('amount', '>', 0)->first();
        $out = $items->where('amount', '<', 0)->first();
        $this->assertNotNull($in);
        $this->assertNotNull($out);
        $ticked = $items->pluck('id')->diff([$in['id'], $out['id']])->values()->all();
        // The bank has not seen the deposit nor the withdrawal yet.
        $statement = round($prepared['book_balance'] - $in['amount'] - $out['amount'], 2);
        $form = ['gl_account_id' => self::BANK, 'start_date' => $start, 'statement_date' => $first, 'item_ids' => $ticked, 'statement_balance' => $statement];

        $this->postJson(route('account.bank-reconciliations.store'), ['statement_balance' => $statement + 5] + $form)->assertStatus(422)->assertJsonValidationErrors('difference_reason');
        $this->postJson(route('account.bank-reconciliations.store'), ['item_ids' => [1]] + $form)->assertStatus(422)->assertJsonValidationErrors('item_ids');
        $this->postJson(route('account.bank-reconciliations.store'), ['statement_date' => now()->addDay()->toDateString()] + $form)->assertStatus(422);
        $this->post(route('account.bank-reconciliations.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $saved = DB::table('bank_reconciliations')->where('created_by', self::COMPANY)->orderByDesc('id')->first();
        $this->assertEqualsWithDelta(0, $saved->difference, 0.001);
        $this->assertEqualsWithDelta($in['amount'], $saved->outstanding_deposits, 0.001);
        $this->assertEqualsWithDelta(-$out['amount'], $saved->outstanding_withdrawals, 0.001);

        // A double click is refused, and cleared lines are not offered again.
        $this->postJson(route('account.bank-reconciliations.store'), $form)->assertStatus(422)->assertJsonValidationErrors('statement_date');
        $next = collect($this->getJson(route('account.bank-reconciliations.items', ['gl_account_id' => self::BANK, 'statement_date' => '2026-04-30']))->assertOk()->json('items'));
        $this->assertTrue($next->pluck('id')->contains($in['id']));
        $this->assertFalse($next->pluck('id')->contains($ticked[0]));

        // With a reason, a difference can be saved and stays visible.
        $this->post(route('account.bank-reconciliations.store'), [
            'gl_account_id' => self::BANK, 'statement_date' => '2026-04-30', 'item_ids' => $next->pluck('id')->all(),
            'statement_balance' => $service->bookBalance(self::BANK, '2026-04-30') - 12.5, 'difference_reason' => 'Bank charge to record',
        ])->assertSessionHasNoErrors();
        $second = DB::table('bank_reconciliations')->where('created_by', self::COMPANY)->orderByDesc('id')->first();
        $this->assertEqualsWithDelta(-12.5, $second->difference, 0.001);

        foreach ([$first => 0.0, '2026-04-30' => -12.5] as $asOf => $difference) {
            $report = $this->report('bank-reconciliation', ['as_of_date' => $asOf]);
            $this->assertEqualsWithDelta($difference, collect($report['rows'])->firstWhere('item', __('Difference'))['amount'], 0.001);
            $this->checkDrills('bank-reconciliation', $report);
        }
        $this->get(route('account.bank-reconciliations.show', $saved->id))->assertOk();

        // Newest first.
        $this->postJson(route('account.bank-reconciliations.undo', $saved->id))->assertStatus(422);
        $this->post(route('account.bank-reconciliations.undo', $second->id))->assertSessionHasNoErrors();
        $this->postJson(route('account.bank-reconciliations.undo', $second->id))->assertStatus(422);
        $this->assertSame('undone', DB::table('bank_reconciliations')->where('id', $second->id)->value('status'));
        $this->assertGreaterThan(0, DB::table('bank_reconciliation_lines')->where('bank_reconciliation_id', $second->id)->count(), 'history is kept');
        $this->assertTrue($service->openItems(self::BANK, $start, '2026-04-30')->pluck('id')->contains($next->pluck('id')->first()));

        // Other company, and staff with only part of the rights.
        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $this->getJson(route('account.bank-reconciliations.show', $saved->id))->assertNotFound();
        $this->postJson(route('account.bank-reconciliations.undo', $saved->id))->assertNotFound();
        $this->postJson(route('account.bank-reconciliations.store'), ['statement_date' => '2026-05-31'] + $form)->assertStatus(422)->assertJsonValidationErrors('gl_account_id');
        $this->signIn($this->staff(['manage-bank-transactions']));
        $this->postJson(route('account.bank-reconciliations.store'), $form)->assertForbidden();
        $this->postJson(route('account.bank-reconciliations.undo', $saved->id))->assertForbidden();

        $this->assertSame($journals, DB::table('journal_entries')->count(), 'nothing is posted');
    }

    public function test_asset_disposal_rules_and_reports(): void
    {
        $journals = DB::table('journal_entries')->count();
        $asset = DB::table('assets as a')->join('asset_depreciations as d', 'd.asset_id', '=', 'a.id')->where('a.created_by', self::COMPANY)
            ->where('a.name', 'like', 'Sony FX6%')->first(['a.id', 'a.purchase_cost']);
        $filters = ['from_date' => '2026-01-01', 'to_date' => '2026-12-31'];
        $total = fn (string $key) => collect($this->report($key, $filters)['rows'])->firstWhere('_style', 'total');
        $before = $total('asset-movement');
        $this->assertEqualsWithDelta($before['cost_opening'] + $before['additions'] + $before['disposals'], $before['cost_closing'], 0.01);
        $form = ['disposal_date' => '2026-06-30', 'disposal_type' => 'sold', 'proceeds' => 9000, 'reason' => 'Sold to a colleague'];
        $url = route('assets.assets.dispose', $asset->id);

        $this->postJson($url, ['disposal_date' => '2020-01-01'] + $form)->assertStatus(422);
        $this->postJson($url, ['disposal_date' => now()->addDay()->toDateString()] + $form)->assertStatus(422);
        $this->postJson($url, ['proceeds' => null] + $form)->assertStatus(422);
        $this->postJson($url, ['reason' => ''] + $form)->assertStatus(422);

        $assignment = DB::table('asset_assignments')->insertGetId([
            'asset_id' => $asset->id, 'user_id' => self::COMPANY, 'assigned_date' => '2026-01-01', 'status' => 'active', 'assigned_by' => self::COMPANY,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson($url, $form)->assertStatus(422);
        DB::table('asset_assignments')->where('id', $assignment)->delete();

        $this->post($url, $form)->assertSessionHasNoErrors();
        $this->postJson($url, $form)->assertStatus(422);
        $this->assertSame(1, DB::table('asset_disposals')->where('active_asset_id', $asset->id)->count());

        $after = $total('asset-movement');
        $this->assertEqualsWithDelta($before['cost_closing'] - $asset->purchase_cost, $after['cost_closing'], 0.01);
        $this->assertEqualsWithDelta($before['cost_opening'], $after['cost_opening'], 0.01, 'the opening balance does not change');
        $this->assertEqualsWithDelta($after['acc_opening'] + $after['charge'] + $after['acc_disposals'], $after['acc_closing'], 0.01);
        $schedule = $total('depreciation-schedule');
        $this->assertEqualsWithDelta($schedule['closing'], $after['acc_closing'], 0.01);
        $this->assertEqualsWithDelta($schedule['removed'], $after['acc_disposals'], 0.01);

        $sold = collect($this->report('asset-disposals', $filters)['rows'])->firstWhere('type', __('Sold'));
        $this->assertEqualsWithDelta($asset->purchase_cost - $sold['accumulated'], $sold['nbv'], 0.01);
        $this->assertEqualsWithDelta(9000 - $sold['nbv'], $sold['gain'], 0.01);

        // Before its disposal date the asset still counts.
        $earlier = collect($this->report('asset-movement', ['from_date' => '2026-01-01', 'to_date' => '2026-05-31'])['rows'])->firstWhere('_style', 'total');
        $this->assertEqualsWithDelta(0, $earlier['disposals'], 0.01);

        $register = app(\Workdo\Assets\Services\FixedAssetRegisterService::class);
        $registerAfter = $register->build('2026-12-15')['totals'];
        $this->assertEqualsWithDelta($after['cost_closing'], $registerAfter['cost'], 0.01);

        // A disposed asset cannot be deleted; undo brings it back and keeps the history.
        $this->delete(route('assets.assets.destroy', $asset->id));
        $this->assertTrue(DB::table('assets')->where('id', $asset->id)->exists());
        $this->delete(route('assets.assets.undo-disposal', $asset->id))->assertSessionHasNoErrors();
        $this->deleteJson(route('assets.assets.undo-disposal', $asset->id))->assertStatus(422);
        $this->assertSame(1, DB::table('asset_disposals')->where('asset_id', $asset->id)->whereNotNull('voided_at')->count());
        $this->assertEqualsWithDelta($before['cost_closing'], $total('asset-movement')['cost_closing'], 0.01);

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $this->postJson($url, $form)->assertNotFound();
        $this->signIn($this->staff(['manage-assets', 'manage-any-assets']));
        $this->postJson($url, $form)->assertForbidden();

        $this->assertSame($journals, DB::table('journal_entries')->count(), 'nothing is posted');
    }

    public function test_journal_report_filters_by_user_type_source_and_status(): void
    {
        $dates = ['from_date' => '2021-01-01', 'to_date' => '2026-12-31'];
        $list = fn (array $filters) => $this->getJson(route('double-entry.reports.journal-entry', $dates + $filters))->assertOk()->json();
        $all = $list([]);
        $this->assertCount(DB::table('journal_entries')->where('created_by', self::COMPANY)->whereBetween('journal_date', array_values($dates))->count(), $all);
        $this->assertSame(count($all), array_sum(array_map(fn ($type) => count($list(['type' => $type])), ['manual', 'automatic', 'imported'])));
        $this->assertCount(DB::table('journal_entries')->where('created_by', self::COMPANY)->where('status', 'reversed')
            ->whereBetween('journal_date', array_values($dates))->count(), $list(['status' => 'reversed']));
        $this->assertCount(0, $list(['user_id' => self::OTHER_COMPANY]));
        $this->assertCount(count($all), $list(['user_id' => self::COMPANY]));

        $options = $this->getJson(route('double-entry.reports.journal-entry.options'))->assertOk()->json();
        $this->assertContains('Zoho Invoice', $options['sources']);
        $this->assertSame([self::COMPANY], array_column($options['users'], 'id'));
        $invoices = $list(['source' => 'Zoho Invoice']);
        $this->assertNotEmpty($invoices);
        foreach ($invoices as $entry) {
            $this->assertStringStartsWith('Zoho Invoice', $entry['reference_type']);
        }
        $this->getJson(route('double-entry.reports.journal-entry', ['type' => 'other']))->assertStatus(422);

        $small = ['from_date' => '2026-12-01', 'to_date' => '2026-12-31', 'type' => 'manual'];
        $this->get(route('double-entry.reports.journal-entry.print', $small))->assertOk();
        $this->get(route('double-entry.reports.journal-entry.excel', $small))->assertOk();
    }

    public function test_the_print_page_gets_no_links_or_instructions(): void
    {
        $this->get(route('double-entry.reports.finance.print', ['report' => 'ap-aging', 'as_of_date' => '2026-12-15']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('report.rows', fn ($rows) => collect($rows)->every(fn ($row) => !isset($row['_drill']) && !isset($row['_link']))));
    }
}
