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

    public function test_boq_cannot_change_while_a_draft_claim_is_open(): void
    {
        $a = $this->line(10, 100);
        $this->post(route('project.claims.store', $this->project->id));
        $c = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();

        $this->put(route('project.boq.items.update', [$this->project->id, $a->id]), ['kind' => 'item', 'description' => 'x', 'quantity' => 20, 'rate' => 100])->assertStatus(422);
        $this->post(route('project.boq.items.store', $this->project->id), ['kind' => 'item', 'description' => 'new', 'quantity' => 1, 'rate' => 1])->assertStatus(422);
        $this->post(route('project.boq.terms', $this->project->id), ['retention_percent' => 5])->assertStatus(422);
        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('b.csv', "type,description,quantity,rate\nitem,Tiles,5,100\n");
        $this->post(route('project.boq.import', $this->project->id), ['file' => $csv])->assertStatus(422);
        $this->assertSame(1, ProjectBoqItem::where('project_id', $this->project->id)->count());

        $this->delete(route('project.claims.destroy', [$this->project->id, $c->id]));
        $this->put(route('project.boq.items.update', [$this->project->id, $a->id]), ['kind' => 'item', 'description' => 'x', 'quantity' => 20, 'rate' => 100])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(20.0, (float) $a->refresh()->quantity, 0.0001);
    }

    /** Paid 5,000 of a line that a variation raised to 13,000 is 38.4615%: the rounded percent must not claim -0.20. */
    public function test_untouched_line_claims_nothing_after_a_variation(): void
    {
        $dig = $this->line(100, 100, 'Dig');
        $con = $this->line(10, 333.33, 'Concrete');
        $this->post(route('project.claims.store', $this->project->id));
        $c1 = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $this->save($c1, [$dig->id => 50]);
        $this->post(route('project.claims.certify', [$this->project->id, $c1->id]));

        $this->post(route('project.variations.store', $this->project->id), ['title' => 'More digging']);
        $v = \Workdo\Taskly\Models\ProjectVariation::where('project_id', $this->project->id)->firstOrFail();
        $this->post(route('project.variations.lines.add', [$this->project->id, $v->id]), ['action' => 'adjust', 'boq_item_id' => $dig->id, 'quantity' => 30]);
        $this->post(route('project.variations.approve', [$this->project->id, $v->id]))->assertSessionHasNoErrors();
        // The page of a decided variation opens.
        $this->get(route('project.variations.show', [$this->project->id, $v->id]))->assertOk();

        $this->post(route('project.claims.store', $this->project->id));
        $c2 = ProjectClaim::where('project_id', $this->project->id)->where('claim_no', 2)->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $c2->gross_this_claim, 0.0001);
        $this->save($c2, [$dig->id => 38.46, $con->id => 100])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(3333.30, (float) $c2->refresh()->gross_this_claim, 0.0001);
        $this->save($c2, [$dig->id => 100, $con->id => 100]);
        $this->assertEqualsWithDelta(11333.30, (float) $c2->refresh()->gross_this_claim, 0.0001, 'the rest of the line can still be claimed in full');
    }

    public function test_a_nearly_paid_line_can_still_be_finished(): void
    {
        $this->assertSame(99.99, BoqClaimCalculator::percentOf(9999.60, 10000.00));
        $r = BoqClaimCalculator::calculate([1 => ['contract_amount' => 10000.00, 'previous_amount' => 9999.60, 'cumulative_percent' => 100]], 0);
        $this->assertSame(0.40, $r['gross_this_claim']);
        $r = BoqClaimCalculator::calculate([1 => ['contract_amount' => 10000.00, 'previous_amount' => 9999.60, 'cumulative_percent' => 99.99]], 0);
        $this->assertSame(0.0, $r['gross_this_claim']);
    }

    public function test_rejected_variation_page_opens(): void
    {
        $this->post(route('project.variations.store', $this->project->id), ['title' => 'No']);
        $v = \Workdo\Taskly\Models\ProjectVariation::where('project_id', $this->project->id)->firstOrFail();
        $this->post(route('project.variations.reject', [$this->project->id, $v->id]));
        $this->get(route('project.variations.show', [$this->project->id, $v->id]))->assertOk();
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

    private function vo(string $title = 'VO'): \Workdo\Taskly\Models\ProjectVariation
    {
        $this->post(route('project.variations.store', $this->project->id), ['title' => $title])->assertRedirect();

        return \Workdo\Taskly\Models\ProjectVariation::where('project_id', $this->project->id)->latest('id')->firstOrFail();
    }

    private function claimTo(ProjectBoqItem $item, float $percent): ProjectClaim
    {
        $this->post(route('project.claims.store', $this->project->id));
        $c = ProjectClaim::where('project_id', $this->project->id)->where('status', 'draft')->firstOrFail();
        $this->save($c, [$item->id => $percent])->assertSessionHasNoErrors();
        $this->post(route('project.claims.certify', [$this->project->id, $c->id]))->assertSessionHasNoErrors();

        return $c->refresh();
    }

    public function test_variation_adds_and_adjusts_lines_and_feeds_the_next_claim(): void
    {
        $a = $this->line(10, 100); // 1000
        $c1 = $this->claimTo($a, 50); // 500 claimed
        $this->assertSame('certified', $c1->status);

        $vo = $this->vo('Extra works');
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo->id]), ['action' => 'adjust', 'boq_item_id' => $a->id, 'quantity' => 4])->assertSessionHasNoErrors();
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo->id]), ['action' => 'add', 'description' => 'Extra piling', 'unit' => 'nr', 'quantity' => 3, 'rate' => 200])->assertSessionHasNoErrors();
        // Nothing changes before approval.
        $this->assertSame(10.0, (float) $a->refresh()->quantity);
        $this->post(route('project.variations.approve', [$this->project->id, $vo->id]))->assertSessionHasNoErrors();

        $this->assertSame(14.0, (float) $a->refresh()->quantity);
        $new = ProjectBoqItem::where('project_id', $this->project->id)->where('variation_id', $vo->id)->firstOrFail();
        $this->assertSame('Extra piling', $new->description);
        $this->assertEqualsWithDelta(1000.0, (float) $vo->refresh()->total_amount, 0.001); // 4x100 + 3x200
        $this->assertSame('approved', $vo->status);

        // Approved variations are final; lines added through variations cannot be edited directly.
        $this->post(route('project.variations.approve', [$this->project->id, $vo->id]))->assertStatus(422);
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo->id]), ['action' => 'adjust', 'boq_item_id' => $a->id, 'quantity' => 1])->assertStatus(422);
        $this->delete(route('project.variations.destroy', [$this->project->id, $vo->id]))->assertStatus(422);
        $this->delete(route('project.boq.items.destroy', [$this->project->id, $new->id]))->assertStatus(422);

        // Next claim: the new line is claimable, the changed line keeps what was paid (500 = 35.71% of 1400).
        $this->post(route('project.claims.store', $this->project->id));
        $c2 = ProjectClaim::where('project_id', $this->project->id)->where('claim_no', 2)->firstOrFail();
        $this->save($c2, [$a->id => 50, $new->id => 100])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(600.0 + 200.0, (float) $c2->refresh()->gross_this_claim, 0.001); // (700-500) + 600
    }

    public function test_variation_cannot_cut_below_zero_or_below_what_was_claimed_or_with_a_draft_claim_open(): void
    {
        $a = $this->line(10, 100);
        $this->claimTo($a, 60); // 600 claimed => at least 6 units must remain
        $vo = $this->vo();
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo->id]), ['action' => 'adjust', 'boq_item_id' => $a->id, 'quantity' => -5]);
        $this->post(route('project.variations.approve', [$this->project->id, $vo->id]))->assertStatus(422);
        $this->assertSame(10.0, (float) $a->refresh()->quantity);

        $vo2 = $this->vo('Smaller cut');
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo2->id]), ['action' => 'adjust', 'boq_item_id' => $a->id, 'quantity' => -4]);
        // A draft claim is open: its amounts came from the old BOQ, so approval waits.
        $this->post(route('project.claims.store', $this->project->id));
        $this->post(route('project.variations.approve', [$this->project->id, $vo2->id]))->assertStatus(422);
        ProjectClaim::where('project_id', $this->project->id)->where('status', 'draft')->get()->each->delete();
        $this->post(route('project.variations.approve', [$this->project->id, $vo2->id]))->assertSessionHasNoErrors();
        $this->assertSame(6.0, (float) $a->refresh()->quantity);

        // Zero quantity, below-zero add, other project's line, empty variation: all refused.
        $vo3 = $this->vo('Bad');
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo3->id]), ['action' => 'adjust', 'boq_item_id' => $a->id, 'quantity' => 0])->assertStatus(422);
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo3->id]), ['action' => 'add', 'description' => 'x', 'quantity' => -1, 'rate' => 1])->assertStatus(422);
        $this->post(route('project.variations.approve', [$this->project->id, $vo3->id]))->assertStatus(422);
    }

    public function test_variation_isolation_and_permissions(): void
    {
        $a = $this->line(10, 100);
        $other = User::factory()->create(['type' => 'company', 'created_by' => null]);
        $foreign = Project::create(['name' => 'Foreign', 'status' => 'Ongoing', 'creator_id' => $other->id, 'created_by' => $other->id]);
        $fi = ProjectBoqItem::create(['project_id' => $foreign->id, 'kind' => 'item', 'sort_order' => 1, 'description' => 'f', 'quantity' => 5, 'rate' => 1, 'creator_id' => $other->id, 'created_by' => $other->id]);
        $fv = \Workdo\Taskly\Models\ProjectVariation::create(['project_id' => $foreign->id, 'vo_no' => 1, 'title' => 'F', 'status' => 'draft', 'created_by' => $other->id]);

        $this->assertContains($this->post(route('project.variations.store', $foreign->id), ['title' => 'x'])->getStatusCode(), [403, 404]);
        $this->assertContains($this->post(route('project.variations.approve', [$foreign->id, $fv->id]))->getStatusCode(), [403, 404]);
        // Own variation cannot touch a foreign BOQ line, and a foreign variation cannot be reached through our project.
        $vo = $this->vo();
        $this->post(route('project.variations.lines.add', [$this->project->id, $vo->id]), ['action' => 'adjust', 'boq_item_id' => $fi->id, 'quantity' => 1])->assertStatus(422);
        $this->assertContains($this->get(route('project.variations.show', [$this->project->id, $fv->id]))->getStatusCode(), [403, 404]);
        $this->assertSame('draft', $fv->refresh()->status);

        $staff = User::factory()->create(['type' => 'staff', 'created_by' => 950]);
        $this->be($staff);
        $this->post(route('project.variations.store', $this->project->id), ['title' => 'x'])->assertForbidden();
        $this->post(route('project.variations.approve', [$this->project->id, $vo->id]))->assertForbidden();
    }

    private function customer(int $tenant = 950): User
    {
        return User::factory()->create(['type' => 'client', 'created_by' => $tenant]);
    }

    public function test_certified_claim_becomes_one_draft_invoice_for_the_net_due(): void
    {
        if (!$this->company->can('create-sales-invoices')) {
            $this->markTestSkipped('Test company lacks create-sales-invoices.');
        }
        $a = $this->line(10, 100);
        $draft = null;
        $this->post(route('project.claims.store', $this->project->id));
        $draft = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $cust = $this->customer();

        // A draft claim cannot be invoiced.
        $this->post(route('project.claims.invoice', [$this->project->id, $draft->id]), ['customer_id' => $cust->id])->assertStatus(422);

        $this->save($draft, [$a->id => 50])->assertSessionHasNoErrors();
        $this->post(route('project.claims.certify', [$this->project->id, $draft->id]))->assertSessionHasNoErrors();
        $draft->refresh(); // gross 500, retention 50, net 450

        $this->post(route('project.claims.invoice', [$this->project->id, $draft->id]), ['customer_id' => $cust->id])->assertSessionHasNoErrors();
        $draft->refresh();
        $invoice = \App\Models\SalesInvoice::findOrFail($draft->sales_invoice_id);
        $this->assertSame('draft', $invoice->status);
        $this->assertSame(950, (int) $invoice->created_by);
        $this->assertSame($cust->id, (int) $invoice->customer_id);
        $this->assertEqualsWithDelta(450.0, (float) $invoice->total_amount, 0.001);
        $this->assertCount(1, $invoice->items);
        $this->assertStringContainsString('Progress claim 1', (string) $invoice->subject);

        // Only one invoice per claim.
        $this->post(route('project.claims.invoice', [$this->project->id, $draft->id]), ['customer_id' => $cust->id])->assertStatus(422);
        $this->assertSame(1, \App\Models\SalesInvoice::where('subject', 'like', '%BOQ Test Tower%')->where('created_by', 950)->count());

        // If the draft invoice is deleted, the claim can be invoiced again.
        $invoice->items()->delete();
        $invoice->delete();
        $this->post(route('project.claims.invoice', [$this->project->id, $draft->id]), ['customer_id' => $cust->id])->assertSessionHasNoErrors();
        $this->assertNotSame($invoice->id, (int) $draft->refresh()->sales_invoice_id);
    }

    public function test_claim_invoice_isolation_and_permissions(): void
    {
        if (!$this->company->can('create-sales-invoices')) {
            $this->markTestSkipped('Test company lacks create-sales-invoices.');
        }
        $a = $this->line(10, 100);
        $this->post(route('project.claims.store', $this->project->id));
        $claim = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $this->save($claim, [$a->id => 50]);
        $this->post(route('project.claims.certify', [$this->project->id, $claim->id]));

        // Another company's customer cannot be used.
        $other = User::factory()->create(['type' => 'company', 'created_by' => null]);
        $foreign = $this->customer($other->id);
        $this->post(route('project.claims.invoice', [$this->project->id, $claim->id]), ['customer_id' => $foreign->id])->assertSessionHasErrors('customer_id');
        $this->assertNull($claim->refresh()->sales_invoice_id);

        // Staff without the permission are refused.
        $staff = User::factory()->create(['type' => 'staff', 'created_by' => 950]);
        $this->be($staff);
        $this->post(route('project.claims.invoice', [$this->project->id, $claim->id]), ['customer_id' => $this->customer()->id])->assertForbidden();
    }

    private function csv(string $content, string $name = 'boq.csv')
    {
        return $this->post(route('project.boq.import', $this->project->id), ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function boqCount(): int
    {
        return ProjectBoqItem::where('project_id', $this->project->id)->count();
    }

    public function test_csv_import_appends_sections_and_items_with_comma_and_semicolon_files(): void
    {
        $this->line(1, 1, 'Existing');
        $this->csv("\xEF\xBB\xBFtype,code,description,unit,quantity,rate\nsection,1,Substructure,,,\nitem,1.1,Excavation,m3,120,18.50\nitem,1.2,\"Concrete, C30\",m3,\"1,045\",310\n\n")->assertSessionHasNoErrors();
        $this->assertSame(4, $this->boqCount());
        $items = ProjectBoqItem::where('project_id', $this->project->id)->orderBy('sort_order')->get();
        $this->assertSame(['Existing', 'Substructure', 'Excavation', 'Concrete, C30'], $items->pluck('description')->all());
        $this->assertSame('section', $items[1]->kind);
        $this->assertEqualsWithDelta(1045.0, (float) $items[3]->quantity, 0.001);
        $orders = $items->pluck('sort_order')->map(fn ($o) => (int) $o)->all();
        $sorted = $orders;
        sort($sorted);
        $this->assertSame($sorted, $orders);
        $this->assertSame(4, count(array_unique($orders)));

        // Semicolon file, decimal commas, header aliases, no type column: a row without qty and rate is a section.
        $this->csv("No;Item;UOM;Qty;Unit rate\nA;Roofing;;;\nA1;Tiles;m2;80;12,50\n")->assertSessionHasNoErrors();
        $this->assertSame(6, $this->boqCount());
        $tiles = ProjectBoqItem::where('project_id', $this->project->id)->where('description', 'Tiles')->firstOrFail();
        $this->assertEqualsWithDelta(12.5, (float) $tiles->rate, 0.001);
        $this->assertSame('section', ProjectBoqItem::where('project_id', $this->project->id)->where('description', 'Roofing')->value('kind'));
    }

    public function test_csv_import_is_all_or_nothing_and_reports_rows(): void
    {
        $r = $this->csv("type,code,description,unit,quantity,rate\nitem,1,Good,m,1,1\nitem,2,,m,1,1\nitem,3,Bad qty,m,abc,5\nitem,4,Neg,m,1,-2\nwall,5,Bad type,m,1,1\nitem,6,No rate,m,1,\n");
        $msg = (string) session('errors')->first('import');
        foreach (['Row 3', 'Row 4', 'Row 5', 'Row 6', 'Row 7'] as $needle) {
            $this->assertStringContainsString($needle, $msg);
        }
        $this->assertSame(0, $this->boqCount());

        $this->csv("code,qty\n1,2\n")->assertSessionHasErrors('import'); // no description column
        $this->csv("description\n")->assertSessionHasErrors('import');      // no lines
        $this->csv("description,quantity,rate\n\xFF\xFE,1,1\n")->assertStatus(422); // not UTF-8
        $this->assertSame(0, $this->boqCount());
        $this->post(route('project.boq.import', $this->project->id), ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('x.exe', 'description')])->assertSessionHasErrors('file');
        $this->assertSame(0, $this->boqCount());
    }

    public function test_csv_import_respects_lock_permissions_and_company(): void
    {
        $this->csv("description,quantity,rate\nX,1,1\n");
        $this->assertSame(1, $this->boqCount());
        $this->get(route('project.boq.template', $this->project->id))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Locked after the first certified claim.
        $item = ProjectBoqItem::where('project_id', $this->project->id)->firstOrFail();
        $this->post(route('project.claims.store', $this->project->id));
        $c = ProjectClaim::where('project_id', $this->project->id)->firstOrFail();
        $this->save($c, [$item->id => 50]);
        $this->post(route('project.claims.certify', [$this->project->id, $c->id]));
        $this->csv("description,quantity,rate\nY,1,1\n")->assertStatus(422);
        $this->assertSame(1, $this->boqCount());

        // Another company's project, and a staff user without permission.
        $other = User::factory()->create(['type' => 'company', 'created_by' => null]);
        $foreign = Project::create(['name' => 'F', 'status' => 'Ongoing', 'creator_id' => $other->id, 'created_by' => $other->id]);
        $up = ['file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('b.csv', "description,quantity,rate\nZ,1,1\n")];
        $this->assertContains($this->post(route('project.boq.import', $foreign->id), $up)->getStatusCode(), [403, 404]);
        $this->assertSame(0, ProjectBoqItem::where('project_id', $foreign->id)->count());
        $this->be(User::factory()->create(['type' => 'staff', 'created_by' => 950]));
        $this->post(route('project.boq.import', $this->project->id), $up)->assertForbidden();
    }
}
