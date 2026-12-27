<?php

namespace Tests\Smoke;

use App\Models\PurchaseReturn;
use App\Models\SalesInvoiceReturn;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use Workdo\Account\Events\UpdateBudgetSpending;
use Workdo\Account\Models\BankTransfer;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\Revenue;
use Workdo\Hrm\Models\PayrollEntry;

/**
 * A posting saves everything or nothing. Each posting is stopped after every single write it makes,
 * and it is also sent by a second request that still sees the document as not posted yet.
 */
class PostingAllOrNothingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    /** The write after which the next posting is stopped; null lets it run. */
    private ?int $failAfter = null;

    private int $writes = 0;

    private bool $failed = false;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        DB::listen(function ($query) {
            if ($this->failAfter === null || !preg_match('/^(insert into|update|delete from) `(journal_|bank_|chart_of_|expenses|revenues|credit_|debit_|sales_invoice_returns|purchase_returns|payroll|warehouse_stocks|budget|goal)/i', $query->sql)) {
                return;
            }
            if (++$this->writes === $this->failAfter) {
                $this->failAfter = null;
                $this->failed = true;
                throw new \RuntimeException('Stopped on purpose');
            }
        });
    }

    public static function postings(): array
    {
        return [
            'bank transfer' => ['transfer'], 'expense' => ['expense'], 'revenue' => ['revenue'],
            'credit note' => ['creditNote'], 'debit note' => ['debitNote'],
            'sales return' => ['salesReturn'], 'purchase return' => ['purchaseReturn'], 'salary' => ['salary'],
        ];
    }

    private function make(string $class, array $values): Model
    {
        $model = (new $class)->forceFill($values + ['creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $model->save();

        return $model;
    }

    /** @return array{0: Model, 1: string, 2: string, 3: string} document, HTTP method, route name, final status */
    private function document(string $kind): array
    {
        $banks = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->orderBy('id')->pluck('id');
        $account = fn ($code) => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
        $totals = ['subtotal' => 100, 'tax_amount' => 5, 'discount_amount' => 0, 'total_amount' => 105];
        $item = ['product_id' => DB::table('product_service_items')->where('created_by', self::COMPANY)->where('purchase_price', '>', 0)->value('id'),
            'unit_price' => 50, 'tax_percentage' => 5, 'tax_amount' => 5, 'total_amount' => 105];
        $customer = DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->first();
        $vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->first();

        switch ($kind) {
            case 'transfer':
                return [$this->make(BankTransfer::class, ['transfer_number' => 'BT-TEST-1', 'transfer_date' => now(), 'from_account_id' => $banks[0],
                    'to_account_id' => $banks[1], 'transfer_amount' => 100, 'transfer_charges' => 5, 'description' => 'Test', 'status' => 'pending']),
                    'post', 'account.bank-transfers.process', 'completed'];
            case 'expense':
                return [$this->make(Expense::class, ['expense_date' => now(), 'bank_account_id' => $banks[0], 'amount' => 100, 'status' => 'approved',
                    'category_id' => DB::table('expense_categories')->where('created_by', self::COMPANY)->value('id'), 'chart_of_account_id' => $account('5200')]),
                    'post', 'account.expenses.post', 'posted'];
            case 'revenue':
                return [$this->make(Revenue::class, ['revenue_date' => now(), 'bank_account_id' => $banks[0], 'amount' => 100, 'status' => 'approved',
                    'category_id' => DB::table('revenue_categories')->where('created_by', self::COMPANY)->value('id'), 'chart_of_account_id' => $account('4100')]),
                    'post', 'account.revenues.post', 'posted'];
            case 'creditNote':
                $note = $this->make(CreditNote::class, $totals + ['customer_id' => $customer->customer_id, 'reason' => 'Test', 'status' => 'draft', 'balance_amount' => 105]);
                $note->items()->create($item + ['quantity' => 2]);

                return [$note, 'post', 'account.credit-notes.approve', 'approved'];
            case 'debitNote':
                $note = $this->make(DebitNote::class, $totals + ['vendor_id' => $vendor->vendor_id, 'reason' => 'Test', 'status' => 'draft', 'balance_amount' => 105]);
                $note->items()->create($item + ['quantity' => 2, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

                return [$note, 'post', 'account.debit-notes.approve', 'approved'];
            case 'salesReturn':
            case 'purchaseReturn':
                $sales = $kind === 'salesReturn';
                $stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
                    ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 5)->first(['product_id', 'warehouse_id']);
                $return = $this->make($sales ? SalesInvoiceReturn::class : PurchaseReturn::class, $totals + ['return_date' => now(),
                    'warehouse_id' => $stock->warehouse_id, 'original_invoice_id' => $sales ? $customer->id : $vendor->id, 'reason' => 'defective', 'status' => 'draft']
                    + ($sales ? ['customer_id' => $customer->customer_id] : ['vendor_id' => $vendor->vendor_id]));
                $line = $return->items()->create(['product_id' => $stock->product_id, 'original_quantity' => 2, 'return_quantity' => 2] + $item);
                $line->taxes()->create(['tax_name' => 'VAT', 'tax_rate' => 5]);

                return [$return, 'post', $sales ? 'sales-returns.approve' : 'purchase-returns.approve', 'approved'];
            case 'salary':
                $payroll = DB::table('payrolls')->insertGetId(['title' => 'Test', 'bank_account_id' => $banks[0], 'is_payroll_paid' => 'unpaid',
                    'pay_period_start' => now()->startOfMonth()->toDateString(), 'pay_period_end' => now()->endOfMonth()->toDateString(), 'pay_date' => now()->endOfMonth()->toDateString(),
                    'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

                return [$this->make(PayrollEntry::class, ['payroll_id' => $payroll, 'net_pay' => 100, 'status' => 'unpaid',
                    'employee_id' => DB::table('employees')->where('created_by', self::COMPANY)->value('user_id')]),
                    'patch', 'hrm.payroll-entries.pay', 'paid'];
        }
    }

    /** Everything a posting can touch, without timestamps. */
    private function books(): array
    {
        $books = [];
        foreach (['journal_entries', 'journal_entry_items', 'bank_transactions', 'bank_accounts', 'chart_of_accounts', 'bank_transfers', 'expenses', 'revenues',
            'credit_notes', 'debit_notes', 'sales_invoice_returns', 'purchase_returns', 'payrolls', 'payroll_entries'] as $table) {
            $books[$table] = DB::table($table)->where('created_by', self::COMPANY)->orderBy('id')->get()
                ->map(fn ($row) => array_diff_key((array) $row, ['updated_at' => 1]))->all();
        }
        foreach (['credit_note_items', 'credit_note_item_taxes', 'debit_note_items', 'debit_note_item_taxes'] as $table) {
            $books[$table] = DB::table($table)->count();
        }
        $books['warehouse_stocks'] = DB::table('warehouse_stocks')->orderBy('id')->pluck('quantity', 'id')->all();

        return $books;
    }

    private function changed(array $before, array $after): array
    {
        return array_values(array_filter(array_keys($before), fn ($table) => $before[$table] != $after[$table]));
    }

    private function send(Model $document, string $method, string $route)
    {
        return $this->from('/dashboard')->{$method}(route($route, $document->getKey()));
    }

    #[DataProvider('postings')]
    public function test_a_posting_that_stops_half_way_saves_nothing(string $kind): void
    {
        $left = [];
        for ($step = 1; $step < 60; $step++) {
            DB::beginTransaction();
            [$document, $method, $route, $done] = $this->document($kind);
            $before = $this->books();
            [$this->failAfter, $this->writes, $this->failed] = [$step, 0, false];
            $response = $this->send($document, $method, $route);
            $this->failAfter = null;
            $status = $document->fresh()->status;

            if (!$this->failed) {
                $response->assertSessionHas('success');
                $this->assertSame($done, $status);
                DB::rollBack();
                break;
            }

            if ($kind === 'transfer') {
                // A stopped transfer is shown as failed; nothing else of it may stay.
                $this->assertSame('failed', $status, "Stopped after write {$step}");
                DB::table('bank_transfers')->where('id', $document->id)->update(['status' => 'pending']);
            }
            if ($changed = $this->changed($before, $this->books())) {
                $left[$step] = implode(', ', $changed);
            }
            DB::rollBack();
        }

        $this->assertGreaterThan(2, $step, 'The posting made no writes');
        $this->assertSame([], $left, 'Half-saved data stays after these writes');
    }

    #[DataProvider('postings')]
    public function test_a_second_click_does_not_post_again(string $kind): void
    {
        [$document, $method, $route, $done] = $this->document($kind);
        $this->send($document, $method, $route)->assertSessionHas('success');
        $before = $this->books();
        $this->assertSame($done, $document->fresh()->status);

        $this->send($document, $method, $route)->assertSessionHas('error');

        $this->assertSame([], $this->changed($before, $this->books()));
    }

    #[DataProvider('postings')]
    public function test_a_second_request_at_the_same_moment_does_not_post_again(string $kind): void
    {
        [$document, $method, $route, $done] = $this->document($kind);
        $other = null;
        // The other request finishes right after this one has read the document.
        Event::listen('eloquent.retrieved: '.$document::class, function ($model) use ($document, $done, &$other) {
            if ($other === null && $model->getKey() === $document->getKey()) {
                $other = true;
                DB::table($document->getTable())->where('id', $document->getKey())->update(['status' => $done]);
                $other = $this->books();
            }
        });

        $this->send($document, $method, $route)->assertSessionHas('error');

        $this->assertIsArray($other);
        $this->assertSame([], $this->changed($other, $this->books()));
        $this->assertSame($done, $document->fresh()->status);
    }

    public function test_a_budget_failure_stops_the_whole_posting(): void
    {
        Event::listen(UpdateBudgetSpending::class, fn () => throw new \Exception('Budget stopped on purpose'));

        $left = [];
        foreach (['expense', 'revenue', 'salary'] as $kind) {
            [$document, $method, $route] = $this->document($kind);
            $before = $this->books();
            $this->send($document, $method, $route);
            if ($changed = $this->changed($before, $this->books())) {
                $left[$kind] = implode(', ', $changed);
            }
        }

        $this->assertSame([], $left);
    }
}
