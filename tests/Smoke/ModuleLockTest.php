<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\ModuleLock;
use Workdo\DoubleEntry\Models\CloseChecklistTask;
use Workdo\DoubleEntry\Services\CloseChecklist;

/**
 * Finance phase 2 D4c (PROVISIONAL): module locks and the checklist Anomaly status. Checks: reference types map to
 * modules (cross-module ones to both); a locked module refuses new, changed and deleted posted journals on or before
 * its date while other modules and later dates pass; nothing is refused while the switch is off; lock and unlock need
 * the permission and a reason, are audited and stay in their company; an Anomaly counts as open and is listed before
 * closing.
 */
class ModuleLockTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const BANK = 1572;
    private const INCOME = 1926;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        setSetting(ModuleLock::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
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

    private function journal(string $type, string $date): JournalEntry
    {
        $journal = JournalEntry::create(['journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $type, 'reference_id' => 0, 'description' => 'D4c',
            'total_debit' => 10, 'total_credit' => 10, 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => self::BANK, 'description' => 'D4c', 'debit_amount' => 10, 'credit_amount' => 0, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => self::INCOME, 'description' => 'D4c', 'debit_amount' => 0, 'credit_amount' => 10, 'created_by' => self::COMPANY]);

        return $journal;
    }

    private function lockSales(string $through = '2031-01-31')
    {
        return $this->post(route('double-entry.close-checklist.module-locks.store'), ['module' => 'sales', 'locked_through' => $through, 'reason' => 'January sales reviewed']);
    }

    public function test_reference_types_map_to_modules(): void
    {
        $this->assertSame(['sales'], ModuleLock::modulesFor('sales_invoice'));
        $this->assertSame(['sales'], ModuleLock::modulesFor('service_invoice_reversal'));
        $this->assertSame(['banking'], ModuleLock::modulesFor('customer_payment'));
        $this->assertSame(['banking'], ModuleLock::modulesFor('Zoho Customer Payment INV-000021'));
        $this->assertSame(['sales', 'banking'], ModuleLock::modulesFor('credit_note_refund'));
        $this->assertSame(['sales', 'inventory'], ModuleLock::modulesFor('sales_invoice_cogs'));
        $this->assertSame(['purchases', 'inventory'], ModuleLock::modulesFor('goods_receipt'));
        $this->assertSame(['inventory'], ModuleLock::modulesFor('stock_count_reversal'));
        $this->assertSame(['payroll'], ModuleLock::modulesFor('payroll'));
        $this->assertSame(['journals'], ModuleLock::modulesFor('Manual Journal'));
        $this->assertSame(['journals'], ModuleLock::modulesFor('fx_revaluation_reversal'));
    }

    public function test_locked_module_refuses_its_journals_on_or_before_the_date(): void
    {
        $existing = $this->journal('sales_invoice', '2031-01-10');
        $this->lockSales()->assertSessionHasNoErrors();

        foreach (['2031-01-15', '2031-01-31'] as $date) {
            try {
                $this->journal('sales_invoice', $date);
                $this->fail("A sales journal on $date should be refused.");
            } catch (PeriodClosedException $e) {
                $this->assertStringContainsString('Sales is locked up to 2031-01-31', $e->getMessage());
            }
        }
        $this->assertNotNull($this->journal('sales_invoice', '2031-02-01')->id, 'after the lock date');
        $this->assertNotNull($this->journal('customer_payment', '2031-01-15')->id, 'another module');
        foreach (['update' => fn () => $existing->update(['description' => 'changed']), 'delete' => fn () => $existing->fresh()->delete()] as $action => $run) {
            try {
                $run();
                $this->fail("A locked sales journal $action should be refused.");
            } catch (PeriodClosedException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('D4c', $existing->fresh()->description);
    }

    public function test_cross_module_journal_is_checked_against_both_and_switch_off_allows(): void
    {
        $this->post(route('double-entry.close-checklist.module-locks.store'), ['module' => 'banking', 'locked_through' => '2031-01-31', 'reason' => 'Bank reconciled'])->assertSessionHasNoErrors();
        $this->expectException(PeriodClosedException::class);
        try {
            $this->journal('credit_note_refund', '2031-01-20');
        } finally {
            setSetting(ModuleLock::ENABLED, 'off', self::COMPANY);
            Cache::forget('company_settings_'.self::COMPANY);
            $this->assertNotNull($this->journal('credit_note_refund', '2031-01-20')->id, 'switch off: no module lock applies');
        }
    }

    public function test_lock_and_unlock_need_permission_reason_and_are_audited(): void
    {
        $this->post(route('double-entry.close-checklist.module-locks.store'), ['module' => 'sales', 'locked_through' => '2031-01-31', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->lockSales()->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'module_lock')->where('action', 'locked')->exists());
        $this->assertSame(0, DB::table('module_locks')->where('company_id', self::OTHER)->whereNotNull('locked_through')->count());

        $this->post(route('double-entry.close-checklist.module-locks.unlock', 'sales'), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('double-entry.close-checklist.module-locks.unlock', 'sales'), ['reason' => 'Late invoice found'])->assertSessionHasNoErrors();
        $row = DB::table('module_locks')->where('company_id', self::COMPANY)->where('module', 'sales')->first();
        $this->assertSame([null, 'Late invoice found'], [$row->locked_through, $row->unlock_reason]);
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'module_lock')->where('action', 'unlocked')->exists());
        $this->assertNotNull($this->journal('sales_invoice', '2031-01-15')->id, 'unlocked');

        $id = DB::table('users')->insertGetId(['name' => 'Lock Staff', 'email' => 'd4c-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['view-close-checklist']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->lockSales()->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        setSetting(ModuleLock::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->lockSales()->assertForbidden();
    }

    public function test_anomaly_counts_as_open_and_is_listed_before_closing(): void
    {
        setSetting(CloseChecklist::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $task = CloseChecklistTask::create(['name' => 'QA bank reconciliation', 'owner_id' => self::COMPANY, 'due_days' => 5, 'sort' => 1, 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $task->forceFill(['created_at' => '2026-10-01 00:00:00'])->save();
        $this->post(route('double-entry.close-checklist.tasks.complete', $task->id), ['month' => '2026-11', 'status' => 'anomaly', 'evidence' => 'Difference of 12.50 not explained'])->assertSessionHasNoErrors();

        $state = app(CloseChecklist::class)->month(self::COMPANY, '2026-11');
        $row = collect($state['rows'])->firstWhere('task_id', $task->id);
        $this->assertSame('anomaly', $row['status']);
        $this->assertGreaterThanOrEqual(1, $state['open']);
        $listed = collect(app(CloseChecklist::class)->openForClosing(self::COMPANY, ['2026-11']))->pluck('task')->all();
        $this->assertContains('QA bank reconciliation (Anomaly)', $listed);
    }
}
