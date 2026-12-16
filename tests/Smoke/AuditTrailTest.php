<?php

namespace Tests\Smoke;

use App\Http\Middleware\StartSession;
use App\Models\AuditLog;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Workdo\Account\Models\BankTransfer;
use Workdo\Hrm\Models\PayrollEntry;

/** The audit helper: one record for each change, saved together with the change or not at all. */
class AuditTrailTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private AuditTrail $audit;

    private int $lastId;

    protected function setUp(): void
    {
        parent::setUp();
        Auth::setUser(User::findOrFail(self::COMPANY));
        $this->audit = app(AuditTrail::class);
        $this->lastId = (int) DB::table('audit_logs')->max('id');
    }

    private function logs()
    {
        return AuditLog::withRestricted()->where('id', '>', $this->lastId)->orderBy('id')->get();
    }

    private function invoice(int $company = self::COMPANY): SalesInvoice
    {
        return SalesInvoice::where('created_by', $company)->whereHas('items')->orderBy('id')->firstOrFail();
    }

    private function copy(SalesInvoice $source): SalesInvoice
    {
        return $this->audit->created(function () use ($source) {
            $invoice = $source->replicate()->forceFill(['invoice_number' => 'AUDIT-TEST-1', 'status' => 'draft', 'quotation_id' => null]);
            $invoice->save();
            foreach ($source->items as $item) {
                $invoice->items()->save($item->replicate());
            }

            return $invoice;
        });
    }

    public function test_a_created_document_is_recorded_with_its_lines(): void
    {
        $source = $this->invoice();
        $invoice = $this->copy($source);

        $this->assertCount(1, $this->logs());
        $log = $this->logs()[0];
        $this->assertSame([self::COMPANY, self::COMPANY, 'sales_invoice', $invoice->id, 'AUDIT-TEST-1', 'created', 'system', false],
            [(int) $log->company_id, (int) $log->user_id, $log->document_type, (int) $log->document_id, $log->document_number, $log->action, $log->source, $log->is_restricted]);
        $this->assertSame(Auth::user()->name, $log->user_name);
        $this->assertNull($log->old_values);
        $this->assertSame('draft', $log->new_values['status']);
        $this->assertCount($source->items->count(), $log->new_values['items']);
        $this->assertNotNull($log->created_at);
    }

    public function test_a_change_keeps_only_what_differs_and_replaced_lines_are_one_record(): void
    {
        $invoice = $this->invoice();
        $line = $invoice->items()->first()->replicate()->forceFill(['quantity' => 77]);

        $this->audit->record($invoice, 'changed', function () use ($invoice, $line) {
            $invoice->update(['subject' => 'Audit subject']);
            $invoice->items()->delete();
            $invoice->items()->save($line);
        });

        $this->assertCount(1, $this->logs());
        $log = $this->logs()[0];
        $this->assertEqualsCanonicalizing(['subject', 'items'], array_keys($log->new_values));
        $this->assertEqualsCanonicalizing(['subject', 'items'], array_keys($log->old_values));
        $this->assertSame('Audit subject', $log->new_values['subject']);
        $this->assertCount(1, $log->new_values['items']);
        $this->assertEquals(77, $log->new_values['items'][0]['quantity']);
        $this->assertNotEquals(77, $log->old_values['items'][0]['quantity']);
    }

    public function test_nothing_is_recorded_when_nothing_changed(): void
    {
        $invoice = $this->invoice();

        $this->assertFalse($this->audit->record($invoice, 'posted', fn () => false));
        // Lines written again with the same content are not a change.
        $this->audit->record($invoice, 'changed', function () use ($invoice) {
            $lines = $invoice->items()->orderBy('id')->get()->map->replicate();
            $invoice->items()->delete();
            $invoice->items()->saveMany($lines);
        });

        $this->assertCount(0, $this->logs());
    }

    public function test_a_deleted_document_keeps_its_old_values(): void
    {
        $invoice = $this->copy($this->invoice());

        $this->audit->record($invoice, 'deleted', function () use ($invoice) {
            $invoice->items()->delete();
            $invoice->delete();
        });

        $log = $this->logs()[1];
        $this->assertSame('deleted', $log->action);
        $this->assertSame('AUDIT-TEST-1', $log->document_number);
        $this->assertNull($log->new_values);
        $this->assertNotEmpty($log->old_values['items']);
        $this->assertNull(SalesInvoice::find($invoice->id));
    }

    public function test_a_failed_audit_record_undoes_the_change(): void
    {
        $invoice = $this->invoice();
        $subject = $invoice->subject;
        AuditLog::creating(fn () => throw new \RuntimeException('Audit stopped on purpose'));

        try {
            $this->audit->record($invoice, 'changed', fn () => $invoice->update(['subject' => 'Must not stay']));
            $this->fail('The audit failure was hidden');
        } catch (\RuntimeException $e) {
            $this->assertSame('Audit stopped on purpose', $e->getMessage());
        }

        $this->assertSame($subject, DB::table('sales_invoices')->where('id', $invoice->id)->value('subject'));
    }

    public function test_a_failed_change_leaves_no_record_and_the_next_one_is_recorded(): void
    {
        $invoice = $this->invoice();
        try {
            $this->audit->record($invoice, 'changed', function () use ($invoice) {
                DB::table('sales_invoices')->where('id', $invoice->id)->update(['subject' => 'Must not stay']);
                throw new \RuntimeException('Stopped on purpose');
            });
        } catch (\RuntimeException) {
        }
        $this->assertCount(0, $this->logs());

        $this->audit->record($invoice, 'changed', fn () => DB::table('sales_invoices')->where('id', $invoice->id)->update(['subject' => 'Second try']));
        $this->assertSame('Second try', $this->logs()->sole()->new_values['subject']);
    }

    public function test_a_change_inside_a_change_of_the_same_document_is_one_record(): void
    {
        $invoice = $this->invoice();

        $this->audit->record($invoice, 'voided', fn () => $this->audit->record($invoice, 'changed', fn () => $invoice->update(['notes' => 'Audit nested'])));

        $this->assertSame('voided', $this->logs()->sole()->action);
    }

    public function test_the_company_comes_from_the_document_and_system_work_needs_no_user(): void
    {
        Auth::forgetUser();
        $invoice = $this->invoice(664);

        $this->audit->withSource('import', fn () => $this->audit->record($invoice, 'changed', fn () => $invoice->update(['notes' => 'Audit import'])));

        $log = $this->logs()->sole();
        $this->assertSame([664, null, null, 'import', $this->audit->batchId()], [(int) $log->company_id, $log->user_id, $log->user_name, $log->source, $log->batch_id]);
    }

    public function test_a_change_from_a_page_shows_the_screen_and_who_logged_in_as_the_user(): void
    {
        $invoice = $this->invoice();
        $change = fn () => app(AuditTrail::class)->record($invoice, 'changed', fn () => $invoice->update(['notes' => uniqid('Audit ')])) ? 'ok' : 'no';
        Route::middleware(StartSession::class)->get('/audit-test', $change);
        Route::get('/api/audit-test', $change);

        $this->withSession(['impersonator_id' => 1])->get('/audit-test')->assertOk();
        $this->get('/api/audit-test')->assertOk();

        $this->assertSame([['screen', 1], ['api', null]], $this->logs()->map(fn ($log) => [$log->source, $log->impersonator_id])->all());
    }

    public function test_salary_records_are_hidden_unless_asked_for(): void
    {
        $this->audit->created(fn () => tap((new PayrollEntry)->forceFill([
            'payroll_id' => DB::table('payrolls')->insertGetId(['title' => 'Audit', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]),
            'employee_id' => DB::table('employees')->where('created_by', self::COMPANY)->value('user_id'),
            'net_pay' => 100, 'status' => 'unpaid', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
        ]))->save());

        $this->assertSame(0, AuditLog::where('id', '>', $this->lastId)->count());
        $this->assertTrue($this->logs()->sole()->is_restricted);
    }

    public function test_records_cannot_be_changed_or_deleted_and_unknown_documents_are_refused(): void
    {
        $this->copy($this->invoice());
        $log = $this->logs()->sole();

        foreach ([fn () => $log->update(['action' => 'other']), fn () => $log->delete(),
            fn () => $this->audit->record(new BankTransfer, 'changed', fn () => null)] as $forbidden) {
            try {
                $forbidden();
                $this->fail('This must be refused');
            } catch (\LogicException) {
            }
        }
        $this->assertSame('created', $this->logs()->sole()->action);
    }
}
