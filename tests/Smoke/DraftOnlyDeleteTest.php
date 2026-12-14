<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** CEO decision 2026-12-13: only draft documents can be deleted; posted, partial, overdue and paid ones stay. */
class DraftOnlyDeleteTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1))]);
    }

    public function test_only_draft_sales_invoices_can_be_deleted(): void
    {
        foreach (['posted', 'partial', 'overdue', 'paid'] as $status) {
            $invoice = SalesInvoice::where('created_by', self::COMPANY)->where('status', $status)->first();
            if (!$invoice) {
                continue;
            }
            $this->from('/sales-invoices')->delete(route('sales-invoices.destroy', $invoice->id))->assertSessionHasErrors('error');
            $this->assertNotNull(SalesInvoice::find($invoice->id), "A $status invoice was deleted.");
        }

        $draft = SalesInvoice::where('created_by', self::COMPANY)->where('status', 'draft')->first();
        if ($draft) {
            $this->from('/sales-invoices')->delete(route('sales-invoices.destroy', $draft->id))->assertSessionHas('success');
            $this->assertNull(SalesInvoice::find($draft->id));
        }
    }

    public function test_only_draft_bills_can_be_deleted(): void
    {
        foreach (['posted', 'partial', 'overdue', 'paid'] as $status) {
            $bill = PurchaseInvoice::where('created_by', self::COMPANY)->where('status', $status)->first();
            if (!$bill) {
                continue;
            }
            $this->from('/purchase-invoices')->delete(route('purchase-invoices.destroy', $bill->id))->assertSessionHasErrors('error');
            $this->assertNotNull(PurchaseInvoice::find($bill->id), "A $status bill was deleted.");
        }
    }
}
