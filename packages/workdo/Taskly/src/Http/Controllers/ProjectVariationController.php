<?php

namespace Workdo\Taskly\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectBoqItem;
use Workdo\Taskly\Models\ProjectClaim;
use Workdo\Taskly\Models\ProjectClaimItem;
use Workdo\Taskly\Models\ProjectVariation;
use Workdo\Taskly\Models\ProjectVariationLine;
use Workdo\Taskly\Services\BoqClaimCalculator;

/**
 * Construction variation orders: approved changes to the BOQ. A variation holds lines that ADD a new BOQ line or ADJUST
 * (more or less of) an existing one. Nothing changes in the BOQ until it is approved; approving applies every line in one
 * transaction. Same company scoping and server-side money rules as ProjectBoqController.
 */
class ProjectVariationController extends Controller
{
    private function allow(string $permission, Project $project): void
    {
        abort_unless(\App\Services\Industry\Industry::allowsBoq(Auth::user()), 404);
        abort_unless(Auth::user()->can($permission) && $project->created_by == creatorId(), 403);
    }

    private function own(Project $project, ProjectVariation $variation): ProjectVariation
    {
        abort_unless($variation->project_id === $project->id && $variation->created_by == creatorId(), 404);

        return $variation;
    }

    private function draft(ProjectVariation $variation): ProjectVariation
    {
        abort_unless($variation->status === 'draft', 422, __('Only a draft variation can be changed.'));

        return $variation;
    }

    public function store(Request $request, Project $project)
    {
        $this->allow('edit-project-boq', $project);
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $variation = DB::transaction(function () use ($project, $data) {
            $no = (int) ProjectVariation::where('project_id', $project->id)->where('created_by', creatorId())->lockForUpdate()->max('vo_no') + 1;

            return ProjectVariation::create($data + ['project_id' => $project->id, 'vo_no' => $no, 'status' => 'draft', 'creator_id' => Auth::id(), 'created_by' => creatorId()]);
        });

        return redirect()->route('project.variations.show', [$project->id, $variation->id]);
    }

    public function show(Project $project, ProjectVariation $variation)
    {
        $this->allow('manage-project-boq', $project);
        $this->own($project, $variation);
        $items = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->where('kind', 'item')->orderBy('sort_order')->get();
        $names = $items->keyBy('id');
        $lines = ProjectVariationLine::where('variation_id', $variation->id)->orderBy('id')->get();

        return Inertia::render('Taskly/ProjectBoq/Variation', [
            'project' => ['id' => $project->id, 'name' => $project->name],
            'variation' => $variation->only(['id', 'vo_no', 'title', 'notes', 'status', 'total_amount']) + ['decided_at' => $variation->decided_at?->toDateTimeString()],
            'lines' => $lines->map(fn ($l) => [
                'id' => $l->id, 'action' => $l->action, 'boq_item_id' => $l->boq_item_id, 'code' => $l->code, 'description' => $l->description, 'unit' => $l->unit,
                'quantity' => (float) $l->quantity, 'rate' => (float) $l->rate,
                'amount' => $variation->status === 'approved' ? (float) $l->amount : BoqClaimCalculator::amount((float) $l->quantity, (float) $l->rate),
            ])->values(),
            // Lines a variation may adjust (current quantity shown so the user sees what it is changing).
            'boq' => $items->map(fn ($i) => ['id' => $i->id, 'code' => $i->code, 'description' => $i->description, 'unit' => $i->unit, 'quantity' => (float) $i->quantity, 'rate' => (float) $i->rate])->values(),
            'can' => ['edit' => Auth::user()->can('edit-project-boq'), 'approve' => Auth::user()->can('approve-project-variations')],
        ]);
    }

    public function update(Request $request, Project $project, ProjectVariation $variation)
    {
        $this->allow('edit-project-boq', $project);
        $this->draft($this->own($project, $variation));
        $variation->update($request->validate(['title' => ['required', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:1000']]));

        return back()->with('success', __('Variation saved.'));
    }

    public function addLine(Request $request, Project $project, ProjectVariation $variation)
    {
        $this->allow('edit-project-boq', $project);
        $this->draft($this->own($project, $variation));
        $data = $request->validate([
            'action' => ['required', 'in:add,adjust'],
            'boq_item_id' => ['required_if:action,adjust', 'nullable', 'integer'],
            'code' => ['nullable', 'string', 'max:30'],
            'description' => ['required_if:action,add', 'nullable', 'string', 'max:500'],
            'unit' => ['nullable', 'string', 'max:20'],
            'quantity' => ['required', 'numeric', 'max:999999999', 'min:-999999999'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        abort_if((float) $data['quantity'] == 0.0, 422, __('The quantity cannot be zero.'));

        if ($data['action'] === 'adjust') {
            $item = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->where('kind', 'item')->find($data['boq_item_id']);
            abort_unless($item, 422, __('Choose a line of this project BOQ.'));
            $line = ['action' => 'adjust', 'boq_item_id' => $item->id, 'code' => $item->code, 'description' => $item->description, 'unit' => $item->unit,
                'quantity' => $data['quantity'], 'rate' => $item->rate];
        } else {
            abort_if((float) $data['quantity'] < 0, 422, __('A new line needs a positive quantity.'));
            $line = ['action' => 'add', 'boq_item_id' => null, 'code' => $data['code'] ?? null, 'description' => $data['description'], 'unit' => $data['unit'] ?? null,
                'quantity' => $data['quantity'], 'rate' => $data['rate'] ?? 0];
        }
        ProjectVariationLine::create($line + ['variation_id' => $variation->id, 'created_by' => creatorId()]);

        return back();
    }

    public function removeLine(Project $project, ProjectVariation $variation, ProjectVariationLine $line)
    {
        $this->allow('edit-project-boq', $project);
        $this->draft($this->own($project, $variation));
        abort_unless($line->variation_id === $variation->id && $line->created_by == creatorId(), 404);
        $line->delete();

        return back();
    }

    public function destroy(Project $project, ProjectVariation $variation)
    {
        $this->allow('edit-project-boq', $project);
        $this->own($project, $variation);
        abort_if($variation->status === 'approved', 422, __('An approved variation cannot be deleted.'));
        DB::transaction(function () use ($variation) {
            ProjectVariationLine::where('variation_id', $variation->id)->delete();
            $variation->delete();
        });

        return redirect()->route('project.boq', $project->id)->with('success', __('Variation deleted.'));
    }

    public function reject(Project $project, ProjectVariation $variation)
    {
        $this->allow('approve-project-variations', $project);
        $this->draft($this->own($project, $variation));
        $variation->update(['status' => 'rejected', 'decided_at' => now(), 'decided_by' => Auth::id()]);

        return back()->with('success', __('Variation rejected.'));
    }

    /**
     * Applies the variation to the BOQ. Refused while a draft claim is open (its amounts were taken from the old BOQ), and
     * for any adjustment that would take a line below zero or below what certified claims already paid for it.
     */
    public function approve(Project $project, ProjectVariation $variation)
    {
        $this->allow('approve-project-variations', $project);
        $this->own($project, $variation);

        DB::transaction(function () use ($project, $variation) {
            $v = ProjectVariation::whereKey($variation->id)->lockForUpdate()->first();
            $this->draft($v);
            abort_if(ProjectClaim::where('project_id', $project->id)->where('created_by', creatorId())->where('status', 'draft')->lockForUpdate()->exists(), 422,
                __('Certify or delete the draft claim before approving a variation.'));
            $lines = ProjectVariationLine::where('variation_id', $v->id)->lockForUpdate()->get();
            abort_if($lines->isEmpty(), 422, __('Add at least one line.'));

            // Net change per existing BOQ line (several lines may touch the same item).
            $changes = $lines->where('action', 'adjust')->groupBy('boq_item_id')->map(fn ($g) => round((float) $g->sum('quantity'), 3));
            $items = ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->whereIn('id', $changes->keys())->lockForUpdate()->get()->keyBy('id');
            $claimed = ProjectClaimItem::query()
                ->join('project_claims', 'project_claims.id', '=', 'project_claim_items.claim_id')
                ->where('project_claims.project_id', $project->id)->where('project_claims.created_by', creatorId())->where('project_claims.status', 'certified')
                ->groupBy('project_claim_items.boq_item_id')->selectRaw('project_claim_items.boq_item_id as id, MAX(project_claim_items.cumulative_amount) as amount')
                ->pluck('amount', 'id');
            foreach ($changes as $itemId => $delta) {
                $item = $items[$itemId] ?? null;
                abort_unless($item, 422, __('A line of this variation no longer exists in the BOQ.'));
                $newQty = round((float) $item->quantity + $delta, 3);
                abort_if($newQty < 0, 422, __('":item" would go below zero.', ['item' => $item->description]));
                abort_if(BoqClaimCalculator::amount($newQty, (float) $item->rate) + 0.005 < (float) ($claimed[$itemId] ?? 0), 422,
                    __('":item" cannot go below what earlier claims already paid.', ['item' => $item->description]));
            }

            $total = 0.0;
            $order = (int) ProjectBoqItem::where('project_id', $project->id)->where('created_by', creatorId())->max('sort_order');
            foreach ($lines as $line) {
                if ($line->action === 'adjust') {
                    $item = $items[$line->boq_item_id];
                    $item->quantity = round((float) $item->quantity + (float) $line->quantity, 3);
                    $item->save();
                    $line->rate = $item->rate;
                } else {
                    $new = ProjectBoqItem::create(['project_id' => $project->id, 'variation_id' => $v->id, 'kind' => 'item', 'sort_order' => ++$order, 'code' => $line->code,
                        'description' => $line->description, 'unit' => $line->unit, 'quantity' => $line->quantity, 'rate' => $line->rate, 'creator_id' => Auth::id(), 'created_by' => creatorId()]);
                    $line->applied_boq_item_id = $new->id;
                }
                $line->amount = BoqClaimCalculator::amount((float) $line->quantity, (float) $line->rate);
                $line->save();
                $total += $line->amount;
            }
            $v->update(['status' => 'approved', 'total_amount' => round($total, 2), 'decided_at' => now(), 'decided_by' => Auth::id()]);
        });

        return back()->with('success', __('Variation approved and applied to the BOQ.'));
    }
}
