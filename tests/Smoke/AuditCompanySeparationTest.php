<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Services\Audit\AuditDocuments;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Workdo\Account\Models\BankReconciliation;
use Workdo\Account\Models\BankTransaction;
use Workdo\Assets\Models\AssetDisposal;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\Pos\Models\Pos;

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
        $this->assertEqualsCanonicalizing([BankReconciliation::class, BankTransaction::class, PettyCashExpense::class, AssetDisposal::class], array_values(array_diff($classes, array_keys($tried))));
        $this->assertGreaterThan(90, count(array_merge(...array_values($tried))));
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

        $values = ['creator_id' => self::OTHER, 'created_by' => self::OTHER];
        foreach (Schema::getColumns($model->getTable()) as $column) {
            if ($column['nullable'] || $column['default'] !== null || $column['auto_increment'] || isset($values[$column['name']])) {
                continue;
            }
            $values[$column['name']] = match (true) {
                $column['type_name'] === 'enum' => explode("'", $column['type'])[1],
                in_array($column['type_name'], ['date', 'datetime', 'timestamp'], true) => now()->toDateString(),
                in_array($column['type_name'], ['varchar', 'text', 'char'], true) => 'other',
                default => 1,
            };
        }
        Schema::disableForeignKeyConstraints();
        $id = DB::table($model->getTable())->insertGetId($values);
        Schema::enableForeignKeyConstraints();

        return $id;
    }
}
