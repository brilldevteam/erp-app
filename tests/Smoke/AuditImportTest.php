<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Jobs\InitializePlanData;
use App\Models\BulkImport;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\ZohoMigrationBatch;
use App\Models\ZohoMigrationStage;
use App\Services\BulkImport\BulkImportRegistry;
use App\Services\CompanyRegistrationService;
use App\Services\ZohoMigration\ZohoMigrationImportService;
use App\Services\ZohoMigration\ZohoPettyCashService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\Customer;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\WarehouseStock;

/** Excel imports leave one audit record for each document, Zoho runs one for the run, and server commands are recorded too. */
class AuditImportTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->signInAsCompany();
        $this->source = 'import';
    }

    /** Sends the confirmed file through the real route. Rows with the same number are the lines of one document. */
    private function import(string $entity, array $rows, string $strategy = 'update', ?int $uploadedBy = null): BulkImport
    {
        $definition = app(BulkImportRegistry::class)->get($entity);
        $preview = [];
        foreach ($rows as $index => $row) {
            $this->assertSame([], $definition->validate($row, self::COMPANY), $entity);
            $duplicate = $definition->duplicate($row, self::COMPANY);
            $preview[] = ['row_number' => $index + 2, 'data' => $row + ['_preexisting_duplicate' => $duplicate], 'errors' => [], 'duplicate' => $duplicate];
        }
        Storage::disk('local')->put('bulk-imports/audit/preview.json', json_encode($preview));
        $import = BulkImport::create(['entity_type' => $entity, 'status' => 'ready', 'original_filename' => 'audit.xlsx', 'file_path' => 'bulk-imports/audit/audit.xlsx',
            'preview_path' => 'bulk-imports/audit/preview.json', 'tenant_id' => self::COMPANY, 'creator_id' => $uploadedBy ?? self::COMPANY]);
        $this->actingAs(User::findOrFail(self::COMPANY));
        $this->postJson(route('bulk-imports.confirm', $import), ['strategy' => $strategy])->assertStatus(202);

        return $import->fresh();
    }

    private function documents(): array
    {
        $item = ['item_sku' => ProductServiceItem::where('created_by', self::COMPANY)->where('sku', 'WZ-ITEM-3001')->value('sku'), 'item_name' => 'WhatsApp CRM Setup', 'quantity' => 2];
        $bank = ['bank_account' => 'Main Bank', 'account_number' => '202610001'];
        $customer = ['customer' => 'Gayan', 'customer_email' => 'gayan@gmail.com'];
        $vendor = ['vendor' => 'Kamal', 'vendor_email' => 'kamal@gmail.com'];

        // entity => [document type, row, changed column, new value]
        return [
            'sales-invoices' => ['sales_invoice', ['invoice_number' => 'AUD-SI', 'invoice_date' => '2026-12-01', 'unit_price' => 50, 'status' => 'draft'] + $customer + $item, 'unit_price', 70],
            'purchase-invoices' => ['purchase_invoice', ['invoice_number' => 'AUD-PI', 'invoice_date' => '2026-12-01', 'unit_price' => 50, 'status' => 'draft'] + $vendor + $item, 'unit_price', 70],
            'quotations' => ['quotation', ['quotation_number' => 'AUD-QT', 'quotation_date' => '2026-12-01', 'due_date' => '2026-12-31', 'unit_price' => 50, 'status' => 'draft'] + $customer + $item, 'unit_price', 70],
            'credit-notes' => ['credit_note', ['credit_note_number' => 'AUD-CN', 'credit_note_date' => '2026-12-01', 'reason' => 'Test', 'unit_price' => 50] + $customer + $item, 'unit_price', 70],
            'debit-notes' => ['debit_note', ['vendor_credit_number' => 'AUD-DN', 'vendor_credit_date' => '2026-12-01', 'reason' => 'Test', 'unit_price' => 50] + $vendor + $item, 'unit_price', 70],
            'customer-payments' => ['customer_payment', ['payment_number' => 'AUD-CP', 'payment_date' => '2026-12-01', 'payment_amount' => 50, 'status' => 'pending'] + $customer + $bank, 'payment_amount', 70],
            'vendor-payments' => ['vendor_payment', ['payment_number' => 'AUD-VP', 'payment_date' => '2026-12-01', 'payment_amount' => 50, 'status' => 'pending'] + $vendor + $bank, 'payment_amount', 70],
            'revenues' => ['revenue', ['revenue_number' => 'AUD-RV', 'revenue_date' => '2026-12-01', 'category' => 'Sales', 'amount' => 50, 'status' => 'draft'] + $bank, 'amount', 70],
            'expenses' => ['expense', ['expense_number' => 'AUD-EX', 'expense_date' => '2026-12-01', 'category' => 'Hosting', 'amount' => 50, 'status' => 'draft'] + $bank, 'amount', 70],
            'bank-transfers' => ['bank_transfer', ['transfer_number' => 'AUD-BT', 'transfer_date' => '2026-12-01', 'from_bank_account' => 'Main Bank', 'to_bank_account' => 'Reserve Bank', 'transfer_amount' => 50,
                'status' => 'pending'], 'transfer_amount', 70],
            'petty-cashes' => ['petty_cash_fund', ['pettycash_number' => 'AUD-PC', 'date' => '2026-12-01', 'opening_balance' => 0, 'added_amount' => 50, 'status' => '0'], 'added_amount', 70],
            'journal-entries' => ['journal_entry', ['journal_number' => 'AUD-JE', 'journal_date' => '2026-12-01', 'description' => 'Test', 'debit_account' => '1005', 'credit_account' => '1010', 'amount' => 50,
                'status' => 'draft'], 'amount', 70],
        ];
    }

    public function test_each_imported_document_has_one_record_for_new_and_for_changed(): void
    {
        $batches = [];
        foreach ($this->documents() as $entity => [$type, $row, $column, $value]) {
            $import = $this->import($entity, [$row]);
            $this->assertSame([1, 0], [(int) $import->imported_rows, (int) $import->updated_rows], $entity.' '.$this->errors($import));
            $this->assertSame(["{$type} created"], $this->recorded(true), $entity);
            $created = $this->last($type);
            $this->assertSame([self::COMPANY, 'import'], [(int) $created->user_id, $created->source]);
            $this->assertStringStartsWith('AUD-', $created->document_number);

            $import = $this->import($entity, [[$column => $value] + $row]);
            $this->assertSame(1, (int) $import->updated_rows, $entity.' '.$this->errors($import));
            $this->assertSame(["{$type} changed"], $this->recorded(true), $entity);
            $this->assertSame($created->document_id, $this->last($type)->document_id);
            $this->assertNotNull($this->last($type)->old_values);

            // The same file again, with "skip": nothing changes and nothing is recorded.
            $this->assertSame(1, (int) $this->import($entity, [$row], 'skip')->skipped_rows, $entity);
            $this->assertSame([], $this->recorded(true), $entity);
            $batches[] = $created->batch_id;
        }
        $this->assertCount(12, $batches);
    }

    public function test_each_imported_master_record_has_one_record_for_new_and_for_changed(): void
    {
        $warehouse = $this->make(Warehouse::class, ['name' => 'Audit Store', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true]);
        $type = DB::table('account_types')->where('created_by', self::COMPANY)->value('name');

        // entity => [record type, row, changed column, new value, stored field]
        $records = [
            'customers' => ['customer', ['user_name' => 'Audit Customer', 'user_email' => 'audit.customer@example.test', 'contact_person_email' => 'other@example.test', 'payment_terms' => '10 days',
                'billing_address_line_1' => 'Street 1'], 'payment_terms', '30 days', 'payment_terms'],
            'vendors' => ['vendor', ['vendor_name' => 'Audit Vendor', 'company_name' => 'Audit Vendor', 'payment_terms' => '10 days', 'billing_address_line_1' => 'Street 1'],
                'payment_terms', '30 days', 'payment_terms'],
            'product-service-categories' => ['product_category', ['name' => 'Audit Category', 'color' => '#111111'], 'color', '#222222', 'color'],
            'product-service-units' => ['product_unit', ['unit_name' => 'audit unit'], 'unit_name', 'AUDIT unit', 'unit_name'],
            'product-service-taxes' => ['tax', ['tax_name' => 'Audit Tax', 'rate' => 5], 'rate', 7, 'rate'],
            'warehouses' => ['warehouse', ['name' => 'Audit Warehouse', 'address' => 'Street', 'city' => 'Doha', 'zip_code' => '1'], 'city', 'Wakra', 'city'],
            'product-service-items' => ['product', ['name' => 'Audit Item', 'sku' => 'AUD-ITEM', 'type' => 'product', 'category' => 'Audit Category', 'unit' => 'audit unit', 'taxes' => 'Audit Tax',
                'sale_price' => 10, 'purchase_price' => 4, 'warehouse' => $warehouse->name, 'quantity' => 6], 'sale_price', 12, 'sale_price'],
            'account-types' => ['account_type', ['category' => 'Assets', 'name' => 'Audit Type', 'code' => 'AUDT', 'normal_balance' => 'debit'], 'description', 'New', 'description'],
            'chart-of-accounts' => ['account', ['account_code' => '5988', 'account_name' => 'Audit Account', 'account_type' => $type, 'normal_balance' => 'debit'], 'account_name', 'New Account', 'account_name'],
            'revenue-categories' => ['revenue_category', ['category_name' => 'Audit Revenue', 'category_code' => 'AUDREV'], 'category_name', 'New Revenue', 'category_name'],
            'expense-categories' => ['expense_category', ['category_name' => 'Audit Expense', 'category_code' => 'AUDEXP'], 'category_name', 'New Expense', 'category_name'],
            'bank-accounts' => ['bank_account', ['account_name' => 'Audit Bank', 'account_number' => '998877665544', 'bank_name' => 'Bank'], 'bank_name', 'New Bank', 'bank_name'],
        ];
        foreach ($records as $entity => [$type, $row, $column, $value, $field]) {
            $definition = app(BulkImportRegistry::class)->get($entity);
            $ready = fn (array $row) => $definition->prepare($row) + ['_mapped_fields' => array_keys($row)];
            $import = $this->import($entity, [$ready($row)]);
            $this->assertSame([1, 0], [(int) $import->imported_rows, (int) $import->updated_rows], $entity.' '.$this->errors($import));
            $this->assertSame($type === 'product' ? ['product created', 'stock_adjustment created'] : ["{$type} created"], $this->recorded(), $entity);
            $created = $this->last($type);
            $this->assertSame([self::COMPANY, 'import'], [(int) $created->user_id, $created->source]);
            $this->assertStringNotContainsString('998877665544', json_encode($created));

            if ($type === 'customer') {
                // A row with an address finds the customer by the contact address, so this one is matched by its name.
                unset($row['user_email']);
            }
            $this->travel(5)->seconds();
            $this->import($entity, [$ready($row)]);
            $this->assertSame([], $this->recorded(), "{$entity}: the same file again");

            $import = $this->import($entity, [$ready([$column => $value] + $row)]);
            $this->assertSame(1, (int) $import->updated_rows, $entity.' '.$this->errors($import));
            $this->assertSame(["{$type} changed"], $this->recorded(), $entity);
            $this->assertEquals([$created->document_id, [$field], $value], [$this->last($type)->document_id, array_keys($this->last($type)->new_values), $this->last($type)->new_values[$field]], $entity);

            $this->assertSame(1, (int) $this->import($entity, [$ready($row)], 'skip')->skipped_rows, $entity);
            $this->assertSame([], $this->recorded(), $entity);
        }
        $this->assertCount(12, $records);
    }

    public function test_a_master_record_whose_audit_record_fails_is_not_imported(): void
    {
        AuditLog::creating(fn ($log) => $log->document_number === 'Audit 1' ? throw new \RuntimeException('audit broken') : null);
        $import = $this->import('product-service-taxes', [['tax_name' => 'Audit 1', 'rate' => 5], ['tax_name' => 'Audit 2', 'rate' => 5]]);
        $this->assertSame(1, (int) $import->imported_rows);
        $this->assertStringContainsString('audit broken', $this->errors($import));
        $this->assertSame(['Audit 2'], DB::table('product_service_taxes')->where('created_by', self::COMPANY)->where('tax_name', 'like', 'Audit _')->pluck('tax_name')->all());
    }

    public function test_setting_up_a_company_has_summary_records(): void
    {
        $company = app(CompanyRegistrationService::class)->create('Audit Company', 'audit.company@example.test', 'Audit-Secret-1');
        $log = $this->last('company_setup');
        $this->assertEquals([$company->id, $company->id, 'Audit Company', 'set_up'], [$log->company_id, $log->document_id, $log->document_number, $log->action]);
        $this->assertEqualsCanonicalizing(['staff', 'client', 'vendor'], $log->new_values['roles']);
        $this->assertContains('manage-profile', $log->new_values['permissions']['staff']);

        // The modules of a plan add the accounts, the hr role and more permissions. The job has nobody signed in.
        auth()->forgetUser();
        $roles = DB::table('roles')->where('created_by', $company->id)->pluck('id', 'name');
        $job = fn () => dispatch_sync(new InitializePlanData($company->id, 'Account,Hrm', $roles['client'], $roles['staff'], self::COMPANY));
        $job();
        $log = $this->last('company_setup');
        $accounts = DB::table('chart_of_accounts')->where('created_by', $company->id)->count();
        $this->assertGreaterThan(30, $accounts);
        $this->assertEquals([$accounts, ['hr'], 'Account,Hrm', self::COMPANY], [$log->new_values['accounts'], $log->new_values['roles'], $log->new_values['modules'], $log->user_id]);
        $this->assertContains('manage-employees', $log->new_values['permissions']['hr']);
        $this->assertNotContains('manage-profile', $log->new_values['permissions']['staff'] ?? []);

        // Again: nothing is added and nothing is recorded.
        $count = AuditLog::where('company_id', $company->id)->count();
        $job();
        $this->assertSame($count, AuditLog::where('company_id', $company->id)->count());
    }

    public function test_a_setup_whose_record_fails_adds_nothing(): void
    {
        $company = app(CompanyRegistrationService::class)->create('Audit Company', 'audit.company@example.test', 'Audit-Secret-1');
        $this->auditBroken = true;
        try {
            dispatch_sync(new InitializePlanData($company->id, 'Account,Hrm'));
            $this->fail('The audit failure was hidden');
        } catch (\RuntimeException $exception) {
            $this->assertSame('audit broken', $exception->getMessage());
        } finally {
            $this->auditBroken = false;
        }
        $this->assertSame(0, DB::table('chart_of_accounts')->where('created_by', $company->id)->count());
        $this->assertSame(0, DB::table('roles')->where('created_by', $company->id)->where('name', 'hr')->count());
    }

    public function test_the_portal_and_opening_stock_commands_are_recorded(): void
    {
        $this->source = 'system';
        $this->artisan('accounts:backfill-party-portals')->assertSuccessful();
        $this->mark();
        $address = ['name' => 'A', 'address_line_1' => 'B'];
        $customer = $this->make(Customer::class, ['customer_code' => 'AUD-C', 'company_name' => 'Audit', 'contact_person_name' => 'Audit', 'billing_address' => $address, 'shipping_address' => $address,
            'same_as_billing' => true]);
        $this->artisan('accounts:backfill-party-portals')->assertSuccessful();
        $this->assertSame(['customer changed'], $this->recorded());
        $this->assertEquals($customer->fresh()->user_id, $this->last('customer')->new_values['user_id']);

        $warehouse = $this->make(Warehouse::class, ['name' => 'Audit Store', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true]);
        [$product, $ingredient] = [$this->make(ProductServiceItem::class, ['name' => 'Audit Cake', 'sku' => 'AUD-1', 'type' => 'product']),
            $this->make(ProductServiceItem::class, ['name' => 'Audit Flour', 'sku' => 'AUD-2', 'type' => 'product'])];
        $this->make(Recipe::class, ['product_id' => $product->id, 'is_active' => true])->items()->create(['ingredient_id' => $ingredient->id, 'quantity' => 1, 'unit' => 'pcs']);
        $this->artisan('bom:opening-stock', ['--company' => self::COMPANY, '--warehouse' => $warehouse->id, '--units' => 50])->assertSuccessful();
        $this->assertSame(['opening_stock set'], $this->recorded());
        $log = $this->last('opening_stock');
        $this->assertContainsEquals(['product_id' => $ingredient->id, 'quantity' => 50], $log->new_values['stocks']);
        $this->assertSame('Audit Flour', $log->labels['product_id'][$ingredient->id]);
        $this->assertEquals(50, WarehouseStock::where('product_id', $ingredient->id)->value('quantity'));
    }

    private function errors(BulkImport $import): string
    {
        return $import->error_path ? (string) Storage::disk('local')->get($import->error_path) : '';
    }

    public function test_all_lines_of_an_invoice_are_in_one_record_and_one_file_is_one_batch(): void
    {
        $row = $this->documents()['sales-invoices'][1];
        $import = $this->import('sales-invoices', [$row, ['unit_price' => 30] + $row, ['invoice_number' => 'AUD-SI-2'] + $row, ['quantity' => 5] + $row]);
        $this->assertSame(4, (int) $import->imported_rows, $this->errors($import));

        $this->assertSame(['sales_invoice created', 'sales_invoice created'], $this->recorded(true));
        $logs = AuditLog::where('document_type', 'sales_invoice')->orderByDesc('id')->limit(2)->get()->sortBy('id')->values();
        $this->assertSame(['AUD-SI', 'AUD-SI-2'], $logs->pluck('document_number')->all());
        $this->assertSame([3, 1], $logs->map(fn ($log) => count($log->new_values['items']))->all());
        $this->assertEquals(410, $logs[0]->new_values['total_amount']);
        $this->assertCount(1, $logs->pluck('batch_id')->unique());

        // Replacing three lines with one is one record with both lists.
        $this->import('sales-invoices', [$row]);
        $this->assertSame(['sales_invoice changed'], $this->recorded(true));
        $log = $this->last('sales_invoice');
        $this->assertSame([3, 1], [count($log->old_values['items']), count($log->new_values['items'])]);
    }

    public function test_the_record_names_the_person_who_confirmed_the_import(): void
    {
        $other = User::where('created_by', self::COMPANY)->where('type', 'client')->value('id');
        $this->import('expenses', [$this->documents()['expenses'][1]], uploadedBy: $other);
        $this->assertSame(self::COMPANY, (int) $this->last('expense')->user_id);
        $this->assertSame((int) $other, (int) Expense::where('expense_number', 'AUD-EX')->value('creator_id'));
    }

    public function test_a_document_whose_record_fails_is_not_imported_and_the_others_are(): void
    {
        $row = $this->documents()['sales-invoices'][1];
        AuditLog::creating(fn ($log) => $log->document_number === 'AUD-SI' ? throw new \RuntimeException('audit broken') : null);

        $import = $this->import('sales-invoices', [$row, ['unit_price' => 30] + $row, ['invoice_number' => 'AUD-SI-2'] + $row]);

        $this->assertSame([1, 3], [(int) $import->imported_rows, (int) $import->processed_rows]);
        $this->assertStringContainsString('audit broken', $this->errors($import));
        $this->assertSame(['AUD-SI-2'], SalesInvoice::where('created_by', self::COMPANY)->where('invoice_number', 'like', 'AUD-SI%')->pluck('invoice_number')->all());
        $this->assertSame(['sales_invoice created'], $this->recorded(true));
    }

    public function test_rows_dated_in_a_closed_month_are_refused_and_the_others_imported(): void
    {
        $this->checkFailure = false;
        $closed = now()->subMonthNoOverflow()->startOfMonth();
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY],
            ['closed_from' => $closed->toDateString(), 'closed_through' => $closed->copy()->endOfMonth()->toDateString()]);
        $row = ['reference' => '', 'description' => 'Audit', 'debit_account' => '5200', 'credit_account' => '1000', 'amount' => '10', 'line_description' => '', 'status' => 'posted'];

        $import = $this->import('journal-entries', [['journal_number' => 'AUD-CLOSED', 'journal_date' => $closed->toDateString()] + $row,
            ['journal_number' => 'AUD-OPEN', 'journal_date' => now()->toDateString()] + $row,
            ['journal_number' => 'AUD-DRAFT', 'journal_date' => $closed->toDateString(), 'status' => 'draft'] + $row]);

        $this->assertStringContainsString($closed->translatedFormat('F Y').' is closed', $this->errors($import));
        $this->assertSame(['AUD-DRAFT', 'AUD-OPEN'], DB::table('journal_entries')->whereIn('journal_number', ['AUD-CLOSED', 'AUD-OPEN', 'AUD-DRAFT'])
            ->orderBy('journal_number')->pluck('journal_number')->all());
    }

    public function test_a_zoho_run_has_one_summary_record_and_a_check_has_none(): void
    {
        $batch = ZohoMigrationBatch::create(['tenant_id' => self::COMPANY, 'created_by' => self::COMPANY, 'name' => 'Audit Zoho', 'status' => 'active', 'workflow_mode' => 'standalone', 'accounting_mode' => 'rebuild',
            'base_currency' => 'QAR', 'source_date_format' => 'dd/MM/yyyy', 'inventory_cutover_at' => now(), 'duplicate_strategy' => 'block', 'ai_enabled' => false]);
        ZohoMigrationStage::create(['batch_id' => $batch->id, 'tenant_id' => self::COMPANY, 'stage_key' => 'petty_cash', 'position' => 23, 'status' => 'not_started']);
        $event = ['batch_id' => $batch->id, 'tenant_id' => self::COMPANY, 'user_id' => self::COMPANY, 'stage_key' => 'sales_invoices'];

        $batch->events()->create(['event_type' => 'stage_validated', 'message' => 'Checked'] + $event);
        $this->assertSame([], $this->recorded(true));

        // A queued job has nobody signed in; the event says who started it.
        auth()->forgetUser();
        $batch->events()->create(['event_type' => 'stage_imported', 'message' => 'Imported', 'metadata' => ['posted' => 7]] + $event);
        $this->assertSame(['zoho_import imported'], $this->recorded(true));
        $log = $this->last('zoho_import');
        $this->assertSame([self::COMPANY, $batch->id, 'Audit Zoho'], [(int) $log->user_id, (int) $log->document_id, $log->document_number]);
        $this->assertEquals(['step' => 'sales_invoices', 'message' => 'Imported', 'result' => ['posted' => 7]], $log->new_values);

        // Nothing was imported, so there is nothing to record.
        app(ZohoPettyCashService::class)->complete($batch, $this->hasPettyCash() ? 'existing' : 'none', self::COMPANY);
        $this->assertSame([], $this->recorded(true));
    }

    private function hasPettyCash(): bool
    {
        return DB::table('petty_cashes')->where('created_by', self::COMPANY)->exists() || DB::table('petty_cash_requests')->where('created_by', self::COMPANY)->exists();
    }

    public function test_the_zoho_command_records_each_document(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([['expense_number', 'expense_date', 'category', 'bank_account', 'amount'], ['AUD-ZX', '2026-12-01', 'Hosting', 'Main Bank', 25]]);
        $file = tempnam(sys_get_temp_dir(), 'audit').'.xlsx';
        (new Xlsx($book))->save($file);
        try {
            $this->artisan('zoho:migrate-import', ['type' => 'expenses', 'file' => $file, '--tenant' => self::COMPANY])->assertSuccessful();
        } finally {
            @unlink($file);
        }
        $this->assertSame(['expense created'], $this->recorded(true));
        $this->assertSame(['AUD-ZX', self::COMPANY], [$this->last('expense')->document_number, (int) $this->last('expense')->user_id]);

        $invoice = SalesInvoice::where('created_by', self::COMPANY)->firstOrFail();
        $bill = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->first();
        $payment = ['payment_date' => '2026-12-01', 'payment_amount' => 5, 'bank_account' => 'Main Bank'];
        $service = app(ZohoMigrationImportService::class);
        $audit = app(\App\Services\Audit\AuditTrail::class);
        $this->assertSame([1, 1], $audit->withSource('import', fn () => [
            $service->importCustomerPayments([$payment + ['payment_number' => 'AUD-ZC', 'customer' => 'Gayan', 'invoice_number' => $invoice->invoice_number]], self::COMPANY, self::COMPANY)['imported'],
            $service->importVendorPayments([$payment + ['payment_number' => 'AUD-ZV', 'vendor' => 'Kamal', 'invoice_number' => $bill->invoice_number]], self::COMPANY, self::COMPANY)['imported'],
        ]));
        $this->assertSame(['customer_payment created', 'vendor_payment created'], $this->recorded(true));
        $this->assertCount(1, $this->last('customer_payment')->new_values['allocations']);
        $this->assertCount(1, $this->last('vendor_payment')->new_values['allocations']);
    }

    public function test_the_repair_command_records_each_journal_it_changes(): void
    {
        $this->source = 'system';
        $this->artisan('double-entry:repair-reports', ['--company' => self::COMPANY]);
        $this->recorded(true);

        // A posted expense without a journal, as the old Zoho command leaves it.
        $expense = $this->make(Expense::class, ['expense_number' => 'AUD-FIX', 'expense_date' => '2026-12-01', 'amount' => 25, 'status' => 'posted', 'bank_account_id' => DB::table('bank_accounts')
            ->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id'), 'category_id' => DB::table('expense_categories')->where('created_by', self::COMPANY)->value('id'),
            'chart_of_account_id' => ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', 'like', '5%')->value('id')]);
        $this->artisan('double-entry:repair-reports', ['--company' => self::COMPANY]);
        $this->assertSame(['journal_entry created'], $this->recorded(true));
        $journal = JournalEntry::where('reference_type', 'expense')->where('reference_id', $expense->id)->sole();
        $right = substr((string) $journal->getRawOriginal('journal_date'), 0, 10);
        $journal->update(['journal_date' => '2020-01-01']);

        $this->artisan('double-entry:repair-reports', ['--company' => self::COMPANY, '--dry-run' => true]);
        $this->assertSame([], $this->recorded(true));
        $this->artisan('double-entry:repair-reports', ['--company' => self::COMPANY]);
        $this->assertSame(['journal_entry changed'], $this->recorded(true));
        $log = $this->last('journal_entry');
        $this->assertSame([$journal->id, '2020-01-01', $right], [(int) $log->document_id, substr($log->old_values['journal_date'], 0, 10), substr($log->new_values['journal_date'], 0, 10)]);
    }

    public function test_the_petty_cash_ledger_command_has_one_summary_record_and_a_dry_run_none(): void
    {
        $account = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1005')->firstOrFail();
        $this->import('journal-entries', [['journal_number' => 'AUD-TOP', 'journal_date' => '2020-01-01', 'description' => 'Top up', 'debit_account' => '1005', 'credit_account' => '1010', 'amount' => 100000, 'status' => 'posted']]);
        $this->recorded(true);

        $this->artisan('petty-cash:import-ledger', ['--company' => self::COMPANY, '--prefix' => 'AUDPC'])->assertSuccessful();
        $this->assertSame([], $this->recorded(true));
        $this->artisan('petty-cash:import-ledger', ['--company' => self::COMPANY, '--prefix' => 'AUDPC', '--apply' => true])->assertSuccessful();
        $this->assertSame(['petty_cash_import imported'], $this->recorded(true));
        $log = $this->last('petty_cash_import');
        $this->assertSame([$account->id, '1005', 'AUDPC'], [(int) $log->document_id, $log->document_number, $log->new_values['number_prefix']]);
        $this->assertGreaterThan(0, $log->new_values['funds']);
    }

    public function test_the_currency_command_has_one_summary_record_for_each_company(): void
    {
        $this->artisan('account:backfill-currency-snapshots')->assertSuccessful();
        $this->mark();
        auth()->forgetUser();
        $ids = DB::table('sales_invoices')->where('created_by', self::COMPANY)->limit(2)->pluck('id');
        DB::table('sales_invoices')->whereIn('id', $ids)->update(['base_amount' => null]);
        $this->source = 'system';

        $this->artisan('account:backfill-currency-snapshots', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame([], $this->recorded(true));
        $this->artisan('account:backfill-currency-snapshots')->assertSuccessful();
        $this->assertSame(['currency_backfill changed'], $this->recorded(true));
        $this->assertSame([['sales_invoices' => 2], null], [$this->last('currency_backfill')->new_values, $this->last('currency_backfill')->user_id]);
        $this->assertSame(0, DB::table('sales_invoices')->whereIn('id', $ids)->whereNull('base_amount')->count());
    }
}
