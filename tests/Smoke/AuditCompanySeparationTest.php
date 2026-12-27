<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Services\Audit\AuditDocuments;
use App\Services\Audit\AuditMasterRecords;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Models\BankTransaction;
use Workdo\Assets\Models\AssetDisposal;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\DoubleEntry\Models\BalanceSheet;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\EmployeeSalary;
use Workdo\Pos\Models\Pos;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;

/** No company can reach an audited document of another company: every route that takes one is tried. */
class AuditCompanySeparationTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    public function test_every_action_on_a_document_of_another_company_is_refused(): void
    {
        $this->signInAsCompany();
        $this->checkFailure = false;
        $classes = array_keys((new \ReflectionMethod(AuditDocuments::class, 'definitions'))->invoke(null, new SalesInvoice()));
        $ids = [];
        $tried = [];
        $problems = [];

        foreach (Routes::getRoutes() as $route) {
            [$parameter, $class] = $this->documentOf($route, $classes);
            if (!$class) {
                continue;
            }
            $id = $ids[$class] ??= $this->documentOfOther($class);
            $values = array_fill_keys($route->parameterNames(), 1);
            $values[$parameter] = $id;
            $uri = '/'.preg_replace_callback('/\{(\w+)(:\w+)?\??\}/', fn ($match) => $values[$match[1]], $route->uri());
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $status = $this->call($method, $uri)->getStatusCode();
                $tried[$class][] = "{$method} {$uri}";
                if (!in_array($status, [401, 403, 404], true)) {
                    $problems[] = "{$method} {$uri} ({$route->getActionName()}) gave {$status}";
                }
            }
        }

        $this->assertSame([], $problems);
        $this->assertSame([], DB::table('audit_logs')->where('id', '>', $this->lastId)->get()->all());
        // These have no route, or one that takes a plain number: see the next test.
        $this->assertEqualsCanonicalizing([BankReconciliation::class, BankTransaction::class, \Workdo\PettyCashManagement\Models\PettyCashCorrection::class, AssetDisposal::class], array_values(array_diff($classes, array_keys($tried))));
        $this->assertGreaterThan(90, count(array_merge(...array_values($tried))));
    }

    public function test_every_action_on_a_master_record_of_another_company_is_refused(): void
    {
        $this->signInAsCompany();
        $this->checkFailure = false;
        $classes = array_keys(AuditMasterRecords::definitions(new SalesInvoice()));
        $ids = $tried = $problems = [];

        foreach (Routes::getRoutes() as $route) {
            [$parameter, $class] = $this->documentOf($route, $classes);
            if (!$class) {
                continue;
            }
            $id = $ids[$class] ??= $this->documentOfOther($class);
            $table = (new $class())->getTable();
            $values = array_fill_keys($route->parameterNames(), 1);
            $values[$parameter] = $id;
            $uri = '/'.preg_replace_callback('/\{(\w+)(:\w+)?\??\}/', fn ($match) => $values[$match[1]], $route->uri());
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $before = DB::table($table)->find($id);
                $response = $this->call($method, $uri);
                $tried[$class][] = "{$method} {$uri}";
                if (DB::table($table)->find($id) != $before) {
                    $problems[] = "{$method} {$uri} CHANGED the record";
                }
                if (!in_array($response->getStatusCode(), [401, 403, 404], true)) {
                    $problems[] = "{$method} {$uri} ({$route->getActionName()}) gave {$response->getStatusCode()} ".json_encode([session('error'), session('success'), session('errors')?->all()]);
                }
                session()->forget(['success', 'error', 'errors']);
            }
        }
        $this->assertSame([], $problems);
        $this->assertSame([], DB::table('audit_logs')->where('id', '>', $this->lastId)->get()->all());
        // Recipes and stock are reached through their product, a salary through its employee, an IFRS
        // mapping through its account (IfrsMappingTest refuses another company's account).
        // A statement email log is created through its customer's route (StatementEmailTest refuses another company's customer).
        // A collection target is saved by user and month (CollectionTargetsTest refuses another company's user).
        $this->assertEqualsCanonicalizing([\Workdo\DoubleEntry\Models\IfrsAccountMapping::class, Recipe::class, StockMovement::class, EmployeeSalary::class,
            \Workdo\Account\Models\StatementEmailLog::class, \Workdo\DoubleEntry\Models\CollectionTarget::class], array_values(array_diff($classes, array_keys($tried))));
        $this->assertGreaterThan(100, count(array_merge(...array_values($tried))));
    }

    public function test_routes_that_take_a_plain_number_refuse_another_company_too(): void
    {
        $this->signInAsCompany();
        $journal = DB::table('journal_entries')->where('created_by', self::OTHER)->value('id');
        DB::table('journal_entries')->where('id', $journal)->update(['entry_type' => 'manual', 'status' => 'draft']);
        $reconciliation = $this->documentOfOther(BankReconciliation::class);
        $movement = DB::table('bank_transactions')->where('created_by', self::OTHER)->value('id');
        $asset = DB::table('assets')->where('created_by', self::OTHER)->value('id');
        $sale = $this->documentOfOther(Pos::class);
        $fund = $this->documentOfOther(PettyCash::class);
        $manual = "/double-entry/ledger-summary/manual-journal-entries/{$journal}";
        $accounts = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('is_active', true)->limit(2)->pluck('id');
        $entry = ['journal_date' => now()->toDateString(), 'description' => 'Not mine', 'reference' => 'X', 'status' => 'draft', 'items' => [
            ['account_id' => $accounts[0], 'debit_amount' => 5, 'credit_amount' => 0], ['account_id' => $accounts[1], 'debit_amount' => 0, 'credit_amount' => 5]]];
        $results = [];
        foreach ([
            "GET /account/bank-reconciliations/{$reconciliation}", "POST /account/bank-reconciliations/{$reconciliation}/undo", "POST /account/bank-transactions/{$movement}/mark-reconciled",
            "GET {$manual}/edit", "PUT {$manual}", "DELETE {$manual}", "POST {$manual}/post", "GET /double-entry/reports/drill/journals/{$journal}",
            "POST /petty-cash-management/attachments/fund/{$fund}", "GET /smart-analytics/operations/pos-detail/{$sale}",
            'GET /invoice/download/'.$this->documentOfOther(SalesInvoice::class),
            "POST /assets/{$asset}/dispose", "DELETE /assets/{$asset}/dispose",
        ] as $request) {
            [$method, $uri] = explode(' ', $request);
            $before = [DB::table('journal_entries')->find($journal), DB::table('bank_transactions')->find($movement), DB::table('bank_reconciliations')->find($reconciliation), DB::table('assets')->find($asset)];
            $results[$request] = $this->call($method, $uri, $method === 'PUT' ? $entry : [])->getStatusCode();
            $this->assertEquals($before, [DB::table('journal_entries')->find($journal), DB::table('bank_transactions')->find($movement), DB::table('bank_reconciliations')->find($reconciliation), DB::table('assets')->find($asset)], $request);
        }
        // The bank line answers with a message, as for a line that does not exist.
        $this->assertSame(302, $results["POST /account/bank-transactions/{$movement}/mark-reconciled"]);
        unset($results["POST /account/bank-transactions/{$movement}/mark-reconciled"]);
        $this->assertSame([], array_filter($results, fn ($status) => !in_array($status, [401, 403, 404], true)));
        $this->assertSame([], $this->recorded(true));
    }

    /** Routes that take a plain number answer for another company exactly as for a number that does not exist. */
    public function test_a_number_of_another_company_tells_nothing(): void
    {
        $this->signInAsCompany();
        $this->checkFailure = false;
        $customer = DB::table('customers')->where('created_by', self::OTHER)->whereNotNull('user_id')->value('user_id');
        $vendor = DB::table('vendors')->where('created_by', self::OTHER)->whereNotNull('user_id')->value('user_id');
        $staff = DB::table('users')->where('created_by', self::OTHER)->value('id');
        DB::table('employees')->where('id', $this->documentOfOther(Employee::class))->update(['user_id' => $staff]);
        $employee = DB::table('employees')->where('user_id', $staff)->first();
        $sheet = DB::table('balance_sheets')->where('created_by', self::OTHER)->value('id') ?? $this->documentOfOther(BalanceSheet::class);
        $problems = [];

        foreach ([
            "GET /account/vendor-payments/vendors/{$vendor}/outstanding", "GET /account/customer-payments/customers/{$customer}/outstanding",
            "GET /account/reports/customer/{$customer}", "GET /account/reports/customer/{$customer}/print",
            "GET /account/reports/vendor/{$vendor}", "GET /account/reports/vendor/{$vendor}/print",
            "GET /double-entry/balance-sheets/{$sheet}", "GET /double-entry/balance-sheets/{$sheet}/print", "GET /double-entry/balance-sheets/{$sheet}/excel",
            "POST /double-entry/balance-sheets/{$sheet}/finalize", "POST /double-entry/balance-sheets/{$sheet}/notes", "DELETE /double-entry/balance-sheets/{$sheet}",
            "GET /hrm/employees/{$employee->id}/get-employee-details", "GET /hrm/employees/{$employee->user_id}/get-employee-details",
            "GET /hrm/users/{$employee->user_id}/leave_types", "GET /hrm/leave-balance/{$employee->user_id}/1", "GET /hrm/employee-shift/{$employee->user_id}",
            "GET /petty-cash-management/users/{$employee->user_id}/categories",
        ] as $request) {
            [$method, $uri] = explode(' ', $request);
            $answers = [];
            preg_match('/\d+/', $uri, $number);
            foreach ([$number[0], '987654321'] as $id) {
                // The way back is the same for both, so that only the answer itself can differ.
                $response = $this->from('/dashboard')->call($method, str_replace($number[0], $id, $uri), [], [], [], ['HTTP_ACCEPT' => 'application/json']);
                $answers[] = [$response->getStatusCode(), preg_replace('/\b'.$id.'\b/', '', (string) $response->getContent())];
            }
            if ($answers[0] !== $answers[1]) {
                $problems[] = [$request, $answers[0][0], substr($answers[0][1], 0, 300), $answers[1][0], substr($answers[1][1], 0, 300)];
            }
        }
        $this->assertSame([], $problems);
    }

    /** Every report, print page and export is opened with filters that point to another company; none of its names may appear. */
    public function test_no_report_shows_a_name_of_another_company(): void
    {
        $this->signInAsCompany();
        $mark = 'FOREIGNMARK';
        $ids = [];
        foreach (['users' => 'name', 'customers' => 'company_name', 'vendors' => 'company_name', 'chart_of_accounts' => 'account_name', 'bank_accounts' => 'account_name',
            'product_service_items' => 'name', 'product_service_categories' => 'name', 'warehouses' => 'name', 'assets' => 'name', 'projects' => 'name',
            'sales_invoices' => 'invoice_number', 'purchase_invoices' => 'invoice_number', 'journal_entries' => 'description', 'petty_cashes' => 'pettycash_number', 'balance_sheets' => null] as $table => $column) {
            $column && DB::table($table)->where('created_by', self::OTHER)->update([$column => DB::raw("CONCAT('{$mark}', id)")]);
            $ids[$table] = DB::table($table)->where('created_by', self::OTHER)->value('id') ?? 987654321;
        }
        $customer = DB::table('sales_invoices')->where('created_by', self::OTHER)->value('customer_id');
        $vendor = DB::table('purchase_invoices')->where('created_by', self::OTHER)->value('vendor_id');
        $account = DB::table('journal_entry_items')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_items.journal_entry_id')
            ->where('journal_entries.created_by', self::OTHER)->value('account_id');
        $filters = [
            'customer_id' => $customer, 'customer' => $customer, 'client_id' => $customer, 'vendor_id' => $vendor, 'vendor' => $vendor, 'user_id' => $customer, 'employee_id' => $customer,
            'account_id' => $account, 'account' => $account, 'chart_of_account_id' => $account, 'account_ids' => [$account], 'bank_account_id' => $ids['bank_accounts'],
            'product_id' => $ids['product_service_items'], 'item_id' => $ids['product_service_items'], 'category_id' => $ids['product_service_categories'],
            'warehouse_id' => $ids['warehouses'], 'asset_id' => $ids['assets'], 'project_id' => $ids['projects'], 'creator_id' => self::OTHER, 'created_by' => self::OTHER, 'company_id' => self::OTHER,
            'format' => 'excel', 'current_id' => $ids['balance_sheets'], 'previous_id' => $ids['balance_sheets'],
            'from_date' => '2020-01-01', 'to_date' => '2030-12-31', 'start_date' => '2020-01-01', 'end_date' => '2030-12-31', 'date_from' => '2020-01-01', 'date_to' => '2030-12-31', 'as_of_date' => '2030-12-31',
        ];
        $opened = 0;
        $leaks = [];

        foreach (Routes::getRoutes() as $route) {
            if (!in_array('GET', $route->methods(), true) || !in_array('auth', $route->gatherMiddleware(), true)
                || !preg_match('/report|print|export|excel|statement|ledger|profit-loss|trial-balance|balance-sheet|aging|analytics|dashboard|outstanding/', $route->uri())) {
                continue;
            }
            $uris = [$route->uri()];
            if ($route->uri() === 'double-entry/reports/finance/{report}' || str_starts_with($route->uri(), 'double-entry/reports/finance/{report}/')) {
                $uris = array_map(fn ($key) => str_replace('{report}', $key, $route->uri()), array_column(FinanceReportRegistry::catalogue(), 'key'));
            } elseif ($route->parameterNames()) {
                continue; // covered by the tests above
            }
            foreach ($uris as $uri) {
                foreach ([[], $filters] as $query) {
                    $response = $this->call('GET', '/'.$uri, $query);
                    $content = $this->contentOf($response->baseResponse);
                    $opened += $response->getStatusCode() === 200 ? 1 : 0;
                    if (str_contains($content, $mark)) {
                        $leaks[] = $uri.($query ? ' with filters' : '').' ...'.substr($content, max(0, strpos($content, $mark) - 80), 160);
                    }
                }
            }
        }
        $this->assertSame([], $leaks);
        $this->assertGreaterThan(300, $opened);
    }

    /** The text of an answer; an Excel file is unpacked first. */
    private function contentOf($response): string
    {
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();
            $content = ob_get_clean();
        } else {
            $content = $response instanceof BinaryFileResponse ? file_get_contents($response->getFile()->getPathname()) : (string) $response->getContent();
        }
        if (str_starts_with($content, 'PK')) {
            $file = tempnam(sys_get_temp_dir(), 'separation-');
            file_put_contents($file, $content);
            $zip = new \ZipArchive();
            $zip->open($file);
            for ($content = '', $index = 0; $index < $zip->numFiles; $index++) {
                $content .= $zip->getFromIndex($index);
            }
            $zip->close();
            unlink($file);
        }

        return $content;
    }

    /** The audited document a route takes, as [parameter name, class]. */
    private function documentOf(Route $route, array $classes): array
    {
        if (!in_array('auth', $route->gatherMiddleware(), true) && !in_array('auth:sanctum', $route->gatherMiddleware(), true)) {
            return [null, null];
        }
        try {
            $signature = $route->signatureParameters(['subClass' => UrlRoutable::class]);
        } catch (\ReflectionException) {
            return [null, null]; // a route to a method that does not exist
        }
        foreach ($signature as $argument) {
            $class = $argument->getType()->getName();
            if (in_array($class, $classes, true)) {
                foreach ($route->parameterNames() as $name) {
                    if ($name === $argument->getName() || $name === \Illuminate\Support\Str::snake($argument->getName())) {
                        return [$name, $class];
                    }
                }
            }
        }

        return [null, null];
    }

    private function documentOfOther(string $class): int
    {
        /** @var Model $model */
        $model = new $class();
        $id = DB::table($model->getTable())->where('created_by', self::OTHER)->value('id');
        if ($id) {
            return (int) $id;
        }

        $values = array_intersect_key(['creator_id' => self::OTHER, 'created_by' => self::OTHER], array_flip(Schema::getColumnListing($model->getTable())));
        foreach (Schema::getColumns($model->getTable()) as $column) {
            if ($column['nullable'] || $column['default'] !== null || $column['auto_increment'] || isset($values[$column['name']])) {
                continue;
            }
            $values[$column['name']] = match (true) {
                $column['type_name'] === 'enum' => explode("'", $column['type'])[1],
                $column['type_name'] === 'json' => '{}',
                in_array($column['type_name'], ['date', 'datetime', 'timestamp'], true) => now()->toDateString(),
                in_array($column['type_name'], ['varchar', 'text', 'char'], true) => 'oth',
                default => 1,
            };
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($model->getTable())->insertGetId($values);
        Schema::enableForeignKeyConstraints();

        return $id;
    }
}
