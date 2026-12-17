<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** Accounting > Period Closing: months, warnings, closing, opening again, the log, and who may do it. */
class PeriodClosingScreenTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    private string $month;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->month = now()->startOfMonth()->subMonth()->format('Y-m');
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
    }

    private function staff(array $permissions): User
    {
        $user = User::where('created_by', self::COMPANY)->whereNotIn('type', ['client', 'vendor', 'company'])->firstOrFail();
        $user->syncRoles([]);
        $user->syncPermissions(Permission::whereIn('name', $permissions)->get());

        return $user->fresh();
    }

    private function page(): array
    {
        return $this->get(route('account.accounting-periods.index'))->assertOk()->viewData('page')['props'];
    }

    private function draft(): void
    {
        $invoice = (array) DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->first();
        unset($invoice['id']);
        DB::table('sales_invoices')->insert(['invoice_number' => 'LOCK-DRAFT', 'status' => 'draft', 'invoice_date' => $this->month.'-05', 'quotation_id' => null] + $invoice);
    }

    public function test_closing_and_opening_a_month_on_the_screen(): void
    {
        $this->draft();
        $months = $this->page()['months'];
        $this->assertSame([now()->format('Y-m'), false, false], [$months[0]['month'], $months[0]['closed'], $months[0]['over']]);

        $check = $this->getJson(route('account.accounting-periods.check', $this->month))->assertOk()->json();
        $this->assertSame(count($months) - 1, $check['count']);
        $this->assertSame(end($months)['label'], $check['first_month']);
        $this->assertSame([], $check['unbalanced']);
        $drafts = collect($check['unfinished'])->firstWhere('label', 'Sales invoices in draft');
        $this->assertGreaterThan(0, $drafts['count']);

        // Not closed before the user has seen what is unfinished.
        $this->post(route('account.accounting-periods.close'), ['month' => $this->month])->assertSessionHas('error', fn ($text) => str_contains($text, 'unfinished'));
        $this->assertFalse($this->page()['months'][1]['closed']);
        session()->forget('error');
        $this->post(route('account.accounting-periods.close'), ['month' => $this->month, 'confirmed' => true])->assertSessionHas('success');

        $props = $this->page();
        $this->assertSame([true, true, User::findOrFail(self::COMPANY)->name], [$props['months'][1]['closed'], $props['months'][1]['last_closed'], $props['months'][1]['by']]);
        $this->assertSame([], array_filter(array_slice($props['months'], 1), fn ($month) => !$month['closed']));
        $this->assertSame(count($months) - 1, $props['log']['total']);
        $this->assertStringContainsString('Sales invoices in draft: '.$drafts['count'], $props['log']['data'][0]['unfinished']);

        $this->post(route('account.accounting-periods.reopen'), ['month' => $this->month, 'reason' => 'no'])->assertSessionHasErrors('reason');
        $this->post(route('account.accounting-periods.reopen'), ['month' => $this->month, 'reason' => 'A late bill'])->assertSessionHas('success');
        $props = $this->page();
        $this->assertSame([false, 'reopened', 'A late bill'], [$props['months'][1]['closed'], $props['log']['data'][0]['action'], $props['log']['data'][0]['reason']]);

        // The same records are in the audit trail, in words.
        $rows = $this->getJson(route('double-entry.audit-trail.list', ['type' => 'accounting_period']))->assertOk()->json('rows');
        $this->assertSame(['Accounting Period', $this->month, 'Reopened'], [$rows[0]['type'], $rows[0]['number'], $rows[0]['action']]);

        foreach ([now()->format('Y-m'), '2026-13', 'abc'] as $bad) {
            session()->forget(['error', 'success', 'errors']);
            $this->post(route('account.accounting-periods.close'), ['month' => $bad, 'confirmed' => true])->assertSessionMissing('success');
        }
        $this->getJson(route('account.accounting-periods.check', '2026-13'))->assertNotFound();
    }

    public function test_each_right_is_checked(): void
    {
        $close = fn () => $this->post(route('account.accounting-periods.close'), ['month' => $this->month, 'confirmed' => true]);
        $reopen = fn () => $this->post(route('account.accounting-periods.reopen'), ['month' => $this->month, 'reason' => 'A late bill']);
        $closed = fn () => DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->value('closed_through') !== null;

        $this->signIn($this->staff(['manage-account']));
        $this->get(route('account.accounting-periods.index'))->assertRedirect();
        $this->getJson(route('account.accounting-periods.check', $this->month))->assertForbidden();
        $close()->assertSessionHas('error');
        $this->assertFalse($closed());

        session()->forget('error');
        $this->signIn($this->staff(['manage-account', 'view-accounting-periods', 'close-accounting-periods']));
        $close()->assertSessionHas('success');
        $this->assertTrue($closed());
        $reopen()->assertSessionHas('error');
        $this->assertTrue($closed());
    }

    public function test_a_company_sees_and_closes_only_its_own_months(): void
    {
        AuditLog::create(['company_id' => self::OTHER, 'document_type' => 'accounting_period', 'document_id' => 1, 'document_number' => '2025-01', 'action' => 'closed',
            'user_name' => 'Somebody else', 'source' => 'screen', 'batch_id' => (string) \Illuminate\Support\Str::uuid()]);
        // A company in the request changes nothing.
        $this->post(route('account.accounting-periods.close'), ['month' => $this->month, 'confirmed' => true, 'company_id' => self::OTHER, 'created_by' => self::OTHER]);

        $this->assertNull(DB::table('accounting_period_locks')->where('company_id', self::OTHER)->value('closed_through'));
        $this->assertNotNull(DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->value('closed_through'));
        $this->assertStringNotContainsString('Somebody else', json_encode($this->page()));
    }
}
