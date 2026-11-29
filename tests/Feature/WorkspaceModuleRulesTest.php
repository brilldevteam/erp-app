<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Keeps the workspace navigation complete: every page in a company menu must belong to an app in
 * resources/js/utils/workspace/module-rules.json. A menu page without a rule would otherwise end up under Admin > More.
 */
class WorkspaceModuleRulesTest extends TestCase
{
    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->data = json_decode(file_get_contents(base_path('resources/js/utils/workspace/module-rules.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Same rule as the browser: the longest prefix that matches the page or a page below it. */
    private function ruleFor(string $path): ?array
    {
        $rules = $this->data['rules'];
        usort($rules, fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        foreach ($rules as $rule) {
            if ($path === $rule[0] || str_starts_with($path, $rule[0] . '/')) {
                return $rule;
            }
        }

        return null;
    }

    /** @return array<string, string> route name => url path, for every page linked from a company menu */
    private function menuPages(): array
    {
        $files = array_merge(
            glob(base_path('packages/workdo/*/src/Resources/js/menus/company-menu.ts')) ?: [],
            [base_path('resources/js/utils/menus/company-menu.ts')]
        );
        $pages = [];
        foreach ($files as $file) {
            preg_match_all("/href:\\s*route\\('([^']+)'/", file_get_contents($file), $found);
            foreach ($found[1] as $name) {
                $route = Route::getRoutes()->getByName($name);
                if ($route) {
                    $pages[$name] = '/' . ltrim($route->uri(), '/');
                }
            }
        }

        return $pages;
    }

    public function test_every_company_menu_page_belongs_to_an_app(): void
    {
        $pages = $this->menuPages();
        $this->assertGreaterThan(80, count($pages), 'The menu files were not read.');

        $missing = [];
        foreach ($pages as $name => $path) {
            if ($path !== '/dashboard' && !$this->ruleFor($path)) {
                $missing[] = "{$name} ({$path})";
            }
        }

        $this->assertSame([], $missing, "Add a rule for these pages to resources/js/utils/workspace/module-rules.json:\n" . implode("\n", $missing));
    }

    public function test_rules_point_at_real_apps_and_groups(): void
    {
        $modules = collect($this->data['modules'])->keyBy('id');

        foreach ($this->data['rules'] as [$prefix, $moduleId, $group]) {
            $this->assertTrue($modules->has($moduleId), "Rule {$prefix} uses an app that does not exist: {$moduleId}");
            $this->assertContains($group, $modules[$moduleId]['groups'], "Rule {$prefix}: group '{$group}' is not listed for {$moduleId}, so it would sort last.");
        }
    }

    public function test_dashboards_are_real_pages_of_an_app(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => '/' . ltrim($route->uri(), '/'))->all();

        foreach ($this->data['dashboards'] as $path) {
            $this->assertContains($path, $uris, "Dashboard {$path} is not a route.");
            $this->assertNotNull($this->ruleFor($path), "Dashboard {$path} has no app.");
        }
    }

    public function test_the_messenger_and_ai_agent_are_tools_not_apps(): void
    {
        $this->assertSame('tools', $this->ruleFor('/messenger')[1]);
        $this->assertSame('tools', $this->ruleFor('/ai-agent/chat-page')[1]);
        $tools = collect($this->data['modules'])->firstWhere('id', 'tools');
        $this->assertTrue($tools['hidden'], 'Tools must not appear as an app tile.');
    }

    public function test_the_longest_rule_wins(): void
    {
        $this->assertSame('sales', $this->ruleFor('/account/customers/12')[1], 'Customers are Sales, not Accounting.');
        $this->assertSame('inventory', $this->ruleFor('/transfers')[1], 'Warehouse transfers are Inventory.');
        $this->assertSame('accounting', $this->ruleFor('/account/bank-transfers')[1], 'Bank transfers stay in Accounting.');
        $this->assertSame('pos', $this->ruleFor('/pos/orders/710')[1]);
        $this->assertSame('inventory', $this->ruleFor('/product-service/stock/movements')[1]);
        $this->assertNull($this->ruleFor('/profile'), 'Profile pages belong to no app.');
    }

    public function test_apps_without_a_menu_dashboard_have_a_real_dashboard_page(): void
    {
        foreach ($this->data['dashboardPages'] as $moduleId => $page) {
            $route = Route::getRoutes()->getByName($page['route']);
            $this->assertNotNull($route, "Dashboard route {$page['route']} does not exist.");
            $this->assertSame($page['path'], '/' . ltrim($route->uri(), '/'), "{$moduleId}: path and route disagree.");
            $this->assertContains($page['path'], $this->data['dashboards'], "{$moduleId}: list the path under dashboards.");
            $this->assertSame($moduleId, $this->ruleFor($page['path'])[1], "{$moduleId}: the dashboard path belongs to another app.");
            $this->assertNotEmpty($page['permissions']);
        }
    }
}
