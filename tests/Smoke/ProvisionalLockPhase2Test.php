<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Support\ProvisionalFeatures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Services\JournalApproval;
use Workdo\Account\Services\ModuleLock;
use Workdo\Account\Services\StatementEmail;
use Workdo\Assets\Services\DepreciationPosting;
use Workdo\DoubleEntry\Services\CreditLimitControl;
use Workdo\DoubleEntry\Services\CreditLimitPreview;
use Workdo\DoubleEntry\Services\CwipCapitalisation;
use Workdo\DoubleEntry\Services\CwipPreview;
use Workdo\DoubleEntry\Services\EclProvisionDrafts;
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;
use Workdo\DoubleEntry\Services\FinanceLoanPosting;
use Workdo\DoubleEntry\Services\FinanceLoans;
use Workdo\DoubleEntry\Services\FxRevaluation;
use Workdo\DoubleEntry\Services\FxRevaluationPosting;
use Workdo\DoubleEntry\Services\GroupConsolidation;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\GroupTranslation;
use Workdo\DoubleEntry\Services\InvoiceWriteOffs;
use Workdo\DoubleEntry\Services\PeriodSchedulePosting;
use Workdo\DoubleEntry\Services\PeriodSchedules;
use Workdo\DoubleEntry\Services\ReversingJournals;
use Workdo\ProductService\Services\StockCosting;

/**
 * Release safeguard for finance phase 2: every switch added after phase 1 reads off while the server lock
 * (FINANCE_PROVISIONAL_FEATURES) is closed, even when the company setting says "on", and switching journal
 * approval on is refused. Phase 1 switches are covered by ProvisionalLockTest.
 */
class ProvisionalLockPhase2Test extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    /** Phase 2 switches with the check that reads each one; parent switches are listed so the child can read on. */
    private function switches(): array
    {
        $c = self::COMPANY;

        return [
            JournalApproval::SETTING => fn () => JournalApproval::enabled($c),
            StatementEmail::ENABLED => fn () => StatementEmail::enabled($c),
            DepreciationPosting::SWITCH => fn () => DepreciationPosting::enabled($c),
            ModuleLock::ENABLED => fn () => ModuleLock::enabled($c),
            CreditLimitControl::ENABLED => fn () => CreditLimitControl::enabled($c),
            InvoiceWriteOffs::ENABLED => fn () => InvoiceWriteOffs::enabled($c),
            EclProvisionDrafts::ENABLED => fn () => EclProvisionDrafts::enabled($c),
            PeriodSchedulePosting::ENABLED => fn () => PeriodSchedulePosting::enabled($c),
            ReversingJournals::ENABLED => fn () => ReversingJournals::enabled($c),
            FxRevaluationPosting::ENABLED => fn () => FxRevaluationPosting::enabled($c),
            FinanceLoanPosting::ENABLED => fn () => FinanceLoanPosting::enabled($c),
            CwipCapitalisation::ENABLED => fn () => CwipCapitalisation::enabled($c),
            StockCosting::ENABLED => fn () => StockCosting::enabled($c),
            StockCosting::AUTHORITATIVE => fn () => StockCosting::authoritative($c),
            GroupTranslation::KEY => fn () => GroupTranslation::on($c),
            'group_consolidation' => fn () => GroupConsolidation::on($c),
        ];
    }

    /** Parents that some phase 2 switches need before they can read on. */
    private function parents(): array
    {
        return [ExpectedCreditLoss::ENABLED, PeriodSchedules::ENABLED, FxRevaluation::ENABLED, FinanceLoans::ENABLED,
            CwipPreview::ENABLED, GroupReporting::ENABLED, CreditLimitPreview::ENABLED];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function setAll(string $value): void
    {
        foreach (array_merge(array_keys($this->switches()), $this->parents()) as $key) {
            if ($key !== 'group_consolidation') {
                setSetting($key, $value, self::COMPANY);
            }
        }
        Cache::forget('company_settings_'.self::COMPANY);
    }

    public function test_every_phase_2_switch_reads_off_while_locked_even_if_the_setting_is_on(): void
    {
        $this->setAll('on');

        config(['provisional.finance' => false, 'provisional.email' => false]);
        foreach ($this->switches() as $key => $read) {
            $this->assertFalse($read(), "$key must read off while the server lock is closed");
        }

        // Opened, the same stored settings read on: the check really reads the switch (GroupConsolidation follows the translation switch).
        config(['provisional.finance' => true, 'provisional.email' => true]);
        foreach ($this->switches() as $key => $read) {
            $this->assertTrue($read(), "$key must read on once the server lock is open and the setting is on");
        }
    }

    public function test_journal_approval_cannot_be_switched_on_while_locked_and_journals_post_directly(): void
    {
        config(['provisional.finance' => false, 'provisional.email' => false]);
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', JournalApproval::SETTING)->delete();
        Cache::forget('company_settings_'.self::COMPANY);

        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])
            ->assertRedirect()->assertSessionHas('error', ProvisionalFeatures::lockedMessage());
        $this->assertNull(DB::table('settings')->where('created_by', self::COMPANY)->where('key', JournalApproval::SETTING)->value('value'));
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => false])->assertRedirect()->assertSessionMissing('error');

        // A stored "on" (for example written straight into the database) does nothing while locked.
        setSetting(JournalApproval::SETTING, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertFalse(JournalApproval::enabled(self::COMPANY));
        $definition = app(\App\Services\BulkImport\Definitions\JournalEntryDefinition::class);
        $row = $definition->prepare(['journal_number' => 'P2-LOCK-1', 'journal_date' => '2031-03-10', 'description' => 'Lock check', 'debit_account' => '5200',
            'credit_account' => '1000', 'amount' => '5', 'status' => 'posted']);
        $this->assertNotContains('Journal approval is on: import journals as draft, then approve and post them.', $definition->validate($row, self::COMPANY));
    }
}
