<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\Industry\Industry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectBoqItem;
use Workdo\Taskly\Models\ProjectClaim;
use Workdo\Taskly\Models\ProjectClaimItem;
use Workdo\Taskly\Services\BoqClaimCalculator;

/** Construction: BOQ, progress claims, retention. Money rules, certification, locking, company isolation. */
class ConstructionBoqTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->be($this->company);
        $this->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1))]);
        foreach (['manage-project-boq', 'edit-project-boq', 'create-project-claims', 'certify-project-claims', 'release-project-retention'] as $p) {
            if (!$this->company->can($p)) {
                $this->markTestSkipped("Test company lacks {$p} (run the Taskly migrations).");
            }
        }
        Industry::set($this->company, 'construction');
        $this->project = Project::create(['name' => 'BOQ Test Tower', 'status' => 'Ongoing', 'creator_id' => 950, 'created_by' => 950]);
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\Cache::forget('company_settings_950');
        \Illuminate\Support\Facades\Cache::forget('company_settings_950_public');
        parent::tearDown();
    }

    private function line(float $qty, float $rate, string $desc = 'Line'): ProjectBoqItem
    {
        return ProjectBoqItem::create(['project_id' => $this->project->id, 'kind' => 'item', 'sort_order' => ProjectBoqItem::count() + 1, 'description' => $desc,
            'unit' => 'm3', 'quantity' => $qty, 'rate' => $rate, 'creator_id' => 950, 'created_by' => 950]);
    }

    private function save(ProjectClaim $claim, array $percents)
    {
        return $this->put(route('project.claims.save', [$this->project->id, $claim->id]), [
            'claim_date' => '2026-12-15',
            'lines' => collect($percents)->map(fn ($p, $id) => ['boq_item_id' => $id, 'cumulative_percent' => $p])->values()->all(),
        ]);
    }

    public function test_calculator_rounds_per_line_and_sums_exactly(): void
    {
        $r = BoqClaimCalculator::calculate([
            1 => ['contract_amount' => 1000.00, 'previous_amount' => 100.00, 'cumulative_percent' => 33.33],
            2 => ['contract_amount' => 250.50, 'previous_amount' => 0.00, 'cumulative_percent' => 100],
        ], 10);
        $this->assertSame(333.30, $r['lines'][1]['cumulative_amount']);
        $this->assertSame(233.30, $r['lines'][1]['this_amount']);
        $this->assertSame(483.80, $r['gross_this_claim']);
        $this->assertSame(48.38, $r['retention_this_claim']);
        $this->assertSame(435.42, $r['net_due']);
        // Out-of-range percent is clamped.
        $this->assertSame(100.0, BoqClaimCalculator::calculate([1 => ['contract_amount' => 10, 'previous_amount' => 0, 'cumulative_percent' => 500]], 0)['lines'][1]['cumulative_percent']);
    }

    public function test_two_claims_retention_release_and_locking(): void
    {
        $a = $this->line(10, 100); // 1000
        $b = $this->line(4, 250);  // 1000
        $this->post(route('project.boq.terms', $this->project->id), ['retention_percent' => 5])->assertSessionHasNoErrors();

        $this->post(route('project.claims.store', $this->project->id))->assertRedirect();
        $c1 = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $this->assertSame(1, $c1->claim_no);
        // Only one draft at a time.
        $this->post(route('project.claims.store', $this->project->id))->assertStatus(422);

        $this->save($c1, [$a->id => 50, $b->id => 0])->assertSessionHasNoErrors();
        $c1->refresh();
        $this->assertEqualsWithDelta(500.0, (float) $c1->gross_this_claim, 0.001);
        $this->assertEqualsWithDelta(25.0, (float) $c1->retention_this_claim, 0.001);
        $this->post(route('project.claims.certify', [$this->project->id, $c1->id]))->assertSessionHasNoErrors();
        $this->assertSame('certified', $c1->refresh()->status);
        $this->save($c1, [$a->id => 60])->assertStatus(422); // certified claims never change

        // BOQ is locked after the first certified claim.
        $this->put(route('project.boq.items.update', [$this->project->id, $a->id]), ['kind' => 'item', 'description' => 'x', 'quantity' => 1, 'rate' => 1])->assertStatus(422);
        $this->delete(route('project.boq.items.destroy', [$this->project->id, $a->id]))->assertStatus(422);
        $this->post(route('project.boq.items.store', $this->project->id), ['kind' => 'item', 'description' => 'new', 'quantity' => 1, 'rate' => 1])->assertStatus(422);

        // Second claim starts from what was paid; it cannot go below it and cannot certify with nothing new.
        $this->post(route('project.claims.store', $this->project->id));
        $c2 = ProjectClaim::where('project_id', $this->project->id)->where('claim_no', 2)->firstOrFail();
        $this->save($c2, [$a->id => 40])->assertStatus(422);
        $this->post(route('project.claims.certify', [$this->project->id, $c2->id]))->assertStatus(422);
        $this->save($c2, [$a->id => 100, $b->id => 25])->assertSessionHasNoErrors();
        $c2->refresh();
        $this->assertEqualsWithDelta(750.0, (float) $c2->gross_this_claim, 0.001); // 500 + 250
        $this->assertEqualsWithDelta(37.5, (float) $c2->retention_this_claim, 0.001);
        $this->post(route('project.claims.certify', [$this->project->id, $c2->id]));

        // Retention held = 25 + 37.5 = 62.5; cannot release more.
        $this->post(route('project.retention.release', $this->project->id), ['release_date' => '2026-12-20', 'amount' => 70])->assertStatus(422);
        $this->post(route('project.retention.release', $this->project->id), ['release_date' => '2026-12-20', 'amount' => 30])->assertSessionHasNoErrors();
        $this->post(route('project.retention.release', $this->project->id), ['release_date' => '2026-12-21', 'amount' => 32.5])->assertSessionHasNoErrors();
        $this->post(route('project.retention.release', $this->project->id), ['release_date' => '2026-12-22', 'amount' => 0.01])->assertStatus(422);
    }

    public function test_browser_amounts_are_ignored_and_other_companys_project_is_untouchable(): void
    {
        $a = $this->line(10, 100);
        $this->post(route('project.claims.store', $this->project->id));
        $c = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $this->put(route('project.claims.save', [$this->project->id, $c->id]), [
            'claim_date' => '2026-12-15', 'lines' => [['boq_item_id' => $a->id, 'cumulative_percent' => 10, 'this_amount' => 99999, 'contract_amount' => 1]], 'net_due' => 99999,
        ])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(100.0, (float) $c->refresh()->net_due + (float) $c->retention_this_claim, 0.001);

        $other = User::factory()->create(['type' => 'company', 'created_by' => null]);
        $foreign = Project::create(['name' => 'Foreign', 'status' => 'Ongoing', 'creator_id' => $other->id, 'created_by' => $other->id]);
        $this->assertContains($this->get(route('project.boq', $foreign->id))->getStatusCode(), [403, 404]);
        $this->assertContains($this->post(route('project.claims.store', $foreign->id))->getStatusCode(), [403, 404]);
        // A claim or line of another project cannot be reached through our own project's URL.
        $fi = ProjectBoqItem::create(['project_id' => $foreign->id, 'kind' => 'item', 'sort_order' => 1, 'description' => 'f', 'quantity' => 1, 'rate' => 1, 'creator_id' => $other->id, 'created_by' => $other->id]);
        $this->assertContains($this->put(route('project.boq.items.update', [$this->project->id, $fi->id]), ['kind' => 'item', 'description' => 'hijack', 'quantity' => 1, 'rate' => 1])->getStatusCode(), [403, 404]);
        $this->assertSame('f', $fi->refresh()->description);
    }

    public function test_only_construction_companies_and_permitted_users_can_use_it(): void
    {
        Industry::set($this->company, 'retail');
        $this->get(route('project.boq', $this->project->id))->assertRedirect(route('dashboard')); // retail: projects app and BOQ are off
        Industry::set($this->company, 'construction');
        $staff = User::factory()->create(['type' => 'staff', 'created_by' => 950]);
        $this->be($staff);
        $this->get(route('project.boq', $this->project->id))->assertForbidden();
        $this->post(route('project.claims.store', $this->project->id))->assertForbidden();
    }
}
