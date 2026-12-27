<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\CwipCost;
use Workdo\DoubleEntry\Models\CwipProject;
use Workdo\DoubleEntry\Services\CwipCapitalisation;
use Workdo\DoubleEntry\Services\CwipPreview;

/**
 * Finance phase 2 D4a (PROVISIONAL): CWIP capitalisation. Checks: balanced Dr asset / Cr CWIP journal on the
 * in-service date, asset and depreciation record created together and linked; project must be "ready"; flagged
 * costs, a cost counted twice, a CWIP balance below the cost and a category without depreciation accounts block it;
 * second request refused; closed month, switch, permission and company isolation; undo posts a compensating journal
 * and removes the asset, and is refused once the asset has a depreciation posting.
 */
class CwipCapitalisationTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const BANK = 1572;       // 1010
    private const CWIP = 1848;       // 1350 Projects on Process
    private const ASSET = 1581;      // 1600 Equipment
    private const ACCUM = 1582;      // 1610
    private const EXPENSE = 1926;    // 5810
    private const CATEGORY = 9;
    private const IN_SERVICE = '2031-01-15';

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        foreach ([CwipPreview::ENABLED, CwipCapitalisation::ENABLED] as $key) {
            setSetting($key, 'on', self::COMPANY);
        }
        Cache::forget('company_settings_'.self::COMPANY);
        DB::table('assets_categories')->where('id', self::CATEGORY)->update(['expense_account_id' => self::EXPENSE, 'accumulated_account_id' => self::ACCUM]);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function journal(int $debitAccount, int $creditAccount, float $amount, string $reference = 'manual', int $referenceId = 0): array
    {
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'QA-CW-'.uniqid(), 'journal_date' => '2030-12-10', 'entry_type' => 'manual', 'reference_type' => $reference,
            'reference_id' => $referenceId, 'description' => 'D4a', 'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'posted',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('journal_entry_items')->insertGetId(['journal_entry_id' => $id, 'description' => 'D4a', 'account_id' => $debitAccount, 'debit_amount' => $amount, 'credit_amount' => 0, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'description' => 'D4a', 'account_id' => $creditAccount, 'debit_amount' => 0, 'credit_amount' => $amount, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $id, 'line' => $line];
    }

    private function project(array $lines, string $status = 'ready'): CwipProject
    {
        $project = CwipProject::create(['number' => 'CWIP-QA-'.uniqid(), 'name' => 'QA warehouse fit-out', 'cwip_account_id' => self::CWIP, 'asset_account_id' => self::ASSET,
            'asset_category_id' => self::CATEGORY, 'status' => $status, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        foreach ($lines as $line) {
            CwipCost::create(['project_id' => $project->id, 'source_type' => 'journal_entry', 'source_id' => $line['id'], 'source_line_id' => $line['line'],
                'source_amount' => DB::table('journal_entry_items')->where('id', $line['line'])->value('debit_amount'), 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        }

        return $project;
    }

    private function capitalise(CwipProject $project, array $extra = [])
    {
        return $this->post(route('double-entry.cwip.capitalise', $project->id), $extra + [
            'in_service_date' => self::IN_SERVICE, 'depreciation_method' => 'straight_line', 'useful_life_years' => 5, 'salvage_value' => 100,
        ]);
    }

    public function test_capitalise_posts_journal_and_creates_asset_and_depreciation(): void
    {
        $project = $this->project([$this->journal(self::CWIP, self::BANK, 600), $this->journal(self::CWIP, self::BANK, 400)]);
        $this->capitalise($project)->assertSessionHasNoErrors();
        $project->refresh();

        $this->assertSame('capitalised', $project->status);
        $journal = DB::table('journal_entries')->find($project->capitalisation_journal_id);
        $this->assertSame([self::IN_SERVICE, 'cwip_capitalisation', 'posted'], [substr((string) $journal->journal_date, 0, 10), $journal->reference_type, $journal->status]);
        $lines = DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->orderBy('id')->get()->map(fn ($l) => [(int) $l->account_id, (float) $l->debit_amount, (float) $l->credit_amount, $l->project_id])->all();
        $this->assertSame([[self::ASSET, 1000.0, 0.0, null], [self::CWIP, 0.0, 1000.0, null]], $lines);

        $asset = DB::table('assets')->find($project->asset_id);
        $this->assertSame([1000.0, self::CATEGORY, self::IN_SERVICE], [(float) $asset->purchase_cost, (int) $asset->category_id, substr((string) $asset->purchase_date, 0, 10)]);
        $dep = DB::table('asset_depreciations')->where('asset_id', $asset->id)->first();
        $this->assertSame(['straight_line', 5, 180.0, self::IN_SERVICE, 0.0], [$dep->depreciation_method, (int) $dep->useful_life_years, (float) $dep->annual_depreciation, substr((string) $dep->depreciation_start_date, 0, 10), (float) $dep->accumulated_depreciation]);
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'cwip_project')->where('document_id', $project->id)->where('action', 'capitalised')->exists());

        // A second request does nothing.
        $journals = DB::table('journal_entries')->count();
        $this->capitalise($project)->assertSessionHasErrors();
        $this->assertSame($journals, DB::table('journal_entries')->count());
    }

    public function test_blockers_stop_capitalisation_and_nothing_is_posted(): void
    {
        $service = app(CwipCapitalisation::class);
        $before = [DB::table('journal_entries')->count(), DB::table('assets')->count()];

        $notReady = $this->project([$this->journal(self::CWIP, self::BANK, 300)], 'under_construction');
        $this->capitalise($notReady)->assertSessionHasErrors('project');
        $this->assertContains('Set the project to "Ready to capitalise" first.', $service->blockers($notReady));

        $outside = $this->project([$this->journal(self::ASSET, self::BANK, 300)]);
        $this->capitalise($outside)->assertSessionHasErrors('project');

        // Bill line plus a line of the same bill's own journal = one cost counted twice.
        $billJournal = $this->journal(self::CWIP, self::BANK, 250, 'purchase_invoice', 987654);
        $twice = $this->project([$billJournal]);
        CwipCost::create(['project_id' => $twice->id, 'source_type' => 'purchase_invoice', 'source_id' => 987654, 'source_line_id' => 987654, 'source_amount' => 250, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->assertTrue(collect($service->blockers($twice))->contains(fn ($b) => str_contains($b, 'counted twice')));

        // The CWIP account was partly emptied by another entry: balance 200 below the cost 500.
        $short = $this->project([$this->journal(self::CWIP, self::BANK, 500)]);
        $this->journal(self::BANK, self::CWIP, 300 + (float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')->where('j.journal_date', '<=', self::IN_SERVICE)->where('i.account_id', self::CWIP)
            ->selectRaw('SUM(i.debit_amount) - SUM(i.credit_amount) as n')->value('n') - 500);
        $this->assertTrue(collect($service->blockers($short, self::IN_SERVICE))->contains(fn ($b) => str_contains($b, 'less than the project cost')));
        $this->capitalise($short)->assertSessionHasErrors('project');

        DB::table('assets_categories')->where('id', self::CATEGORY)->update(['accumulated_account_id' => null]);
        $noAccount = $this->project([$this->journal(self::CWIP, self::BANK, 100)]);
        $this->assertTrue(collect($service->blockers($noAccount))->contains(fn ($b) => str_contains($b, 'accumulated depreciation account')));

        $this->assertSame($before, [DB::table('journal_entries')->count() - 6, DB::table('assets')->count()]);
    }

    public function test_closed_month_switch_permission_and_isolation(): void
    {
        $project = $this->project([$this->journal(self::CWIP, self::BANK, 800)]);
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2000-01-01', 'closed_through' => '2031-01-31', 'updated_at' => now()]);
        $this->capitalise($project)->assertSessionHasErrors('in_service_date');
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->delete();

        setSetting(CwipCapitalisation::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->capitalise($project)->assertForbidden();
        setSetting(CwipCapitalisation::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);

        $id = DB::table('users')->insertGetId(['name' => 'CWIP Staff', 'email' => 'd4a-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-cwip']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->capitalise($project)->assertForbidden();

        $this->login(User::findOrFail(self::OTHER));
        $this->capitalise($project)->assertNotFound();
        $this->assertNull($project->fresh()->capitalisation_journal_id);
    }

    public function test_undo_posts_compensating_journal_and_is_refused_after_depreciation(): void
    {
        $project = $this->project([$this->journal(self::CWIP, self::BANK, 1200)]);
        $this->capitalise($project)->assertSessionHasNoErrors();
        $project->refresh();
        $assetId = $project->asset_id;
        $original = $project->capitalisation_journal_id;

        $this->post(route('double-entry.cwip.undo-capitalisation', $project->id), ['reason' => 'Wrong in-service date'])->assertSessionHasNoErrors();
        $project->refresh();
        $this->assertSame(['ready', null, null], [$project->status, $project->asset_id, $project->capitalisation_journal_id]);
        $this->assertNull(DB::table('assets')->find($assetId));
        $this->assertSame(0, DB::table('asset_depreciations')->where('asset_id', $assetId)->count());
        $undo = DB::table('journal_entry_items')->where('journal_entry_id', $project->undo_journal_id)->orderBy('id')->get()->map(fn ($l) => [(int) $l->account_id, (float) $l->debit_amount, (float) $l->credit_amount])->all();
        $this->assertSame([[self::ASSET, 0.0, 1200.0], [self::CWIP, 1200.0, 0.0]], $undo);
        $this->assertSame('posted', DB::table('journal_entries')->where('id', $original)->value('status'));

        // Capitalise again, then a depreciation posting blocks the undo.
        $this->capitalise($project)->assertSessionHasNoErrors();
        $project->refresh();
        DB::table('asset_depreciation_postings')->insert(['created_by' => self::COMPANY, 'asset_id' => $project->asset_id, 'month' => '2031-02', 'amount' => 10, 'journal_entry_id' => $project->capitalisation_journal_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->post(route('double-entry.cwip.undo-capitalisation', $project->id), ['reason' => 'Too late'])->assertSessionHasErrors('project');
        $this->assertSame('capitalised', $project->fresh()->status);
    }
}
