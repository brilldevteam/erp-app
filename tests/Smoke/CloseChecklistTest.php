<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\CloseChecklistItem;
use Workdo\DoubleEntry\Models\CloseChecklistTask;
use Workdo\DoubleEntry\Services\CloseChecklist;

/**
 * Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist.
 * Checks: off by default; tasks with owners of the same company; completion with evidence, once per month, never for a
 * month that has not started; undo keeps the history; audit; the checklist never closes or reopens a month and the
 * Accounting Periods close only shows open tasks (no new block); flags for closed and reopened months, overdue tasks and
 * missing owners; permissions; company isolation; screen/print/Excel parity.
 */
class CloseChecklistTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 4;
    private const OTHER = 664;

    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        $this->month = now()->startOfMonth()->subMonth()->format('Y-m');
    }

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
    }

    private function switchOn(int $company): void
    {
        setSetting(CloseChecklist::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions): User
    {
        $user = User::where('created_by', self::HOME)->whereNotIn('type', ['client', 'vendor', 'company'])->firstOrFail();
        $user->syncRoles([]);
        $user->syncPermissions(Permission::whereIn('name', $permissions)->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function task(array $values = []): CloseChecklistTask
    {
        $this->post(route('double-entry.close-checklist.tasks.store'), $values + ['name' => 'Bank reconciliation '.uniqid(), 'owner_id' => self::HOME, 'due_days' => 5])->assertSessionHasNoErrors();

        return CloseChecklistTask::where('created_by', self::HOME)->latest('id')->firstOrFail();
    }

    private function complete(CloseChecklistTask $task, array $values = [])
    {
        return $this->post(route('double-entry.close-checklist.tasks.complete', $task), $values + ['month' => $this->month, 'status' => 'done', 'evidence' => 'Statement matched, file BR-11.']);
    }

    private function report(string $asOf): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'close-checklist', 'as_of_date' => $asOf]))->assertOk()->json();
    }

    private function lock(): ?string
    {
        return DB::table('accounting_period_locks')->where('company_id', self::HOME)->value('closed_through');
    }

    public function test_off_by_default_and_changes_refused_while_off(): void
    {
        $this->login(self::HOME);
        $this->assertFalse(CloseChecklist::enabled(self::HOME));
        $this->get(route('double-entry.close-checklist.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', false));
        $this->post(route('double-entry.close-checklist.tasks.store'), ['name' => 'Off task'])->assertForbidden();
        $this->assertSame([], $this->report(now()->toDateString())['rows']);
        $this->assertSame([], $this->getJson(route('account.accounting-periods.check', $this->month))->assertOk()->json('checklist'));
    }

    public function test_tasks_completion_evidence_undo_and_audit(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $audit = DB::table('audit_logs')->max('id');

        // The owner must be an active user of the same company.
        $this->post(route('double-entry.close-checklist.tasks.store'), ['name' => 'Foreign owner', 'owner_id' => self::OTHER])->assertSessionHasErrors('owner_id');
        $this->post(route('double-entry.close-checklist.tasks.store'), ['name' => 'Client owner', 'owner_id' => User::where('created_by', self::HOME)->where('type', 'client')->value('id')])->assertSessionHasErrors('owner_id');
        $task = $this->task();

        $this->complete($task, ['evidence' => ''])->assertSessionHasErrors('evidence');
        $this->complete($task, ['evidence_link' => 'javascript:alert(1)'])->assertSessionHasErrors('evidence_link');
        $this->complete($task, ['month' => now()->addMonth()->format('Y-m')])->assertSessionHasErrors('month');
        $this->complete($task, ['month' => '2026-13'])->assertSessionHasErrors('month');
        $this->complete($task, ['evidence_link' => 'https://example.com/br-11'])->assertSessionHasNoErrors();
        $this->complete($task)->assertSessionHasErrors('task');                                   // once per month
        $this->assertSame(1, CloseChecklistItem::where('task_id', $task->id)->active()->count());

        $item = CloseChecklistItem::where('task_id', $task->id)->firstOrFail();
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => 'Wrong statement used'])->assertSessionHasNoErrors();
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => 'Twice over'])->assertSessionHasErrors('item');
        $this->assertNotNull($item->fresh()->undone_at, 'undone record stays');
        $this->complete($task)->assertSessionHasNoErrors();
        $this->assertSame([2, 1], [CloseChecklistItem::where('task_id', $task->id)->count(), CloseChecklistItem::where('task_id', $task->id)->active()->count()]);

        // A task is switched off, never deleted; a switched-off task cannot be finished.
        $this->put(route('double-entry.close-checklist.tasks.update', $task), ['name' => $task->name, 'owner_id' => self::HOME, 'is_active' => false])->assertSessionHasNoErrors();
        $this->complete($task, ['month' => now()->format('Y-m')])->assertSessionHasErrors('task');

        $actions = DB::table('audit_logs')->where('id', '>', $audit)->where('company_id', self::HOME)->whereIn('document_type', ['close_checklist_task', 'close_checklist_item'])
            ->pluck('action')->all();
        foreach (['created', 'completed', 'undone', 'changed'] as $action) {
            $this->assertContains($action, $actions);
        }
    }

    public function test_checklist_never_closes_or_reopens_and_the_close_only_warns(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $before = $this->lock();
        $task = $this->task(['due_days' => 0]);
        $this->complete($task)->assertSessionHasNoErrors();
        $item = CloseChecklistItem::where('task_id', $task->id)->firstOrFail();
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => 'Checking the close'])->assertSessionHasNoErrors();
        $this->assertSame($before, $this->lock(), 'finishing or undoing a task does not close or reopen a month');

        // The close check lists the open task; it is not added to the confirmations that the closing asks for.
        $check = $this->getJson(route('account.accounting-periods.check', $this->month))->assertOk()->json();
        $this->assertSame([$this->month, $task->name, true], [$check['checklist'][0]['month'], $check['checklist'][0]['task'], $check['checklist'][0]['overdue']]);
        $this->assertNotContains($task->name, array_column($check['unfinished'], 'label'));
        $this->post(route('account.accounting-periods.close'), ['month' => $this->month, 'confirmed' => true])->assertSessionHas('success');
        $this->assertSame($this->month, substr((string) $this->lock(), 0, 7), 'an open checklist task does not stop the closing');

        // Finished after the closing: allowed, the month stays closed, and it is flagged.
        $this->complete($task)->assertSessionHasNoErrors();
        $this->assertSame($this->month, substr((string) $this->lock(), 0, 7));
        $row = app(CloseChecklist::class)->month(self::HOME, $this->month)['rows'][0];
        $this->assertContains('Finished after the month was closed.', $row['flags']);

        // The month is opened again after the task was finished: flagged to check again.
        $this->travel(1)->seconds();
        $this->post(route('account.accounting-periods.reopen'), ['month' => $this->month, 'reason' => 'Late supplier bill'])->assertSessionHas('success');
        $state = app(CloseChecklist::class)->month(self::HOME, $this->month);
        $this->assertFalse($state['closed']);
        $this->assertContains('The month was reopened after this was finished: check it again.', $state['rows'][0]['flags']);
        $this->assertSame('done', $state['rows'][0]['status']);
    }

    public function test_overdue_owner_and_switched_off_task_states(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $due = $this->task(['due_days' => 0]);
        $later = $this->task(['due_days' => 365]);
        $noOwner = $this->task(['owner_id' => null, 'due_days' => null]);
        $off = $this->task();
        $this->put(route('double-entry.close-checklist.tasks.update', $off), ['name' => $off->name, 'is_active' => false])->assertSessionHasNoErrors();

        $rows = collect(app(CloseChecklist::class)->month(self::HOME, $this->month)['rows'])->keyBy('task_id');
        $this->assertSame('overdue', $rows[$due->id]['status']);
        $this->assertSame('open', $rows[$later->id]['status']);
        $this->assertSame(['open', null], [$rows[$noOwner->id]['status'], $rows[$noOwner->id]['due']]);
        $this->assertContains('No owner set.', $rows[$noOwner->id]['flags']);
        $this->assertFalse($rows->has($off->id), 'a switched-off task without a record is not shown');
        // A task does not count for months long before it was made.
        $this->assertSame([], app(CloseChecklist::class)->month(self::HOME, '2025-01')['rows']);

        $report = $this->report(now()->subMonth()->endOfMonth()->toDateString());
        $summary = collect($report['summary'])->pluck('value', 'label');
        $this->assertSame([3, 3, 1, 1], [$summary['Tasks'], $summary['Not done'], $summary['Of which overdue'], $summary['Tasks that need a look']]);
    }

    public function test_permissions_and_company_isolation(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $task = $this->task();
        $this->complete($task)->assertSessionHasNoErrors();
        $item = CloseChecklistItem::where('task_id', $task->id)->firstOrFail();

        // Another company: no access to this company's tasks or records, and none in its report.
        $this->login(self::OTHER);
        $this->switchOn(self::OTHER);
        $this->put(route('double-entry.close-checklist.tasks.update', $task), ['name' => 'Taken'])->assertNotFound();
        $this->post(route('double-entry.close-checklist.tasks.complete', $task), ['month' => $this->month, 'status' => 'done', 'evidence' => 'Not mine at all'])->assertNotFound();
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => 'Not mine at all'])->assertNotFound();
        $this->get(route('double-entry.close-checklist.index', ['month' => $this->month]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('state.rows', fn ($rows) => collect($rows)->where('task_id', $task->id)->isEmpty()));
        $this->assertStringNotContainsString($task->name, json_encode($this->report(now()->subMonth()->endOfMonth()->toDateString())));

        // Staff with view only: sees the page, cannot change or finish.
        $staff = $this->staff(['view-close-checklist', 'manage-double-entry-reports']);
        $this->login($staff);
        $this->get(route('double-entry.close-checklist.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false)->where('canComplete', false));
        $this->post(route('double-entry.close-checklist.tasks.store'), ['name' => 'Staff task'])->assertForbidden();
        $this->post(route('double-entry.close-checklist.items.undo', $item), ['reason' => 'Staff undo try'])->assertForbidden();

        // Staff with the complete right: only for tasks the staff member owns.
        $staff = $this->staff(['view-close-checklist', 'complete-close-checklist', 'manage-double-entry-reports']);
        $this->login(self::HOME);
        $own = $this->task(['owner_id' => $staff->id]);
        $this->login($staff);
        $this->complete($task, ['month' => now()->format('Y-m')])->assertForbidden();
        $this->complete($own)->assertSessionHasNoErrors();

        // Report rights: without the checklist right, no rows.
        $staff = $this->staff(['manage-double-entry-reports']);
        $this->login($staff);
        $this->get(route('double-entry.close-checklist.index'))->assertForbidden();
        $report = $this->report(now()->subMonth()->endOfMonth()->toDateString());
        $this->assertSame([], $report['rows']);
        $this->assertContains('You do not have the right to see the close checklist.', $report['notes']);
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $task = $this->task(['name' => 'VAT return check S11']);
        $this->task(['name' => 'Payroll accrual S11', 'due_days' => 0]);
        $this->complete($task, ['evidence' => 'Return filed, ref VAT-11'])->assertSessionHasNoErrors();
        $asOf = now()->subMonth()->endOfMonth()->toDateString();
        $data = $this->report($asOf);
        $this->get(route('double-entry.reports.finance.print', ['report' => 'close-checklist', 'as_of_date' => $asOf]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->map(fn ($r) => [$r['task'], $r['status'], $r['evidence']])->all()
                    == collect($data['rows'])->map(fn ($r) => [$r['task'], $r['status'], $r['evidence']])->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'close-checklist', 'as_of_date' => $asOf]))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
        foreach ($data['rows'] as $row) {
            $line = collect($sheet)->first(fn ($r) => in_array($row['task'], $r, true));
            $this->assertNotNull($line, $row['task']);
            $this->assertContains($row['status'], $line);
        }
        $flat = json_encode($sheet);
        $this->assertStringContainsString('Return filed, ref VAT-11', $flat);
        $this->assertStringContainsString('never closes or reopens a month', $flat);
        $this->assertSame(['Done', 'Overdue'], collect($data['rows'])->pluck('status')->sort()->values()->all());
    }
}
