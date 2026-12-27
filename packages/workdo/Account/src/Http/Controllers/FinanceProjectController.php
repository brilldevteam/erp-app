<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Http\Requests\FinanceProjectRequest;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Services\DeletionGuard;
use Workdo\Account\Services\FinanceProjects;

/** Shakir #51 (C1a stage 7): the company's list of finance projects, under Accounting > System Setup. */
class FinanceProjectController extends Controller
{
    public function index(Request $request, FinanceProjects $projects)
    {
        if (!Auth::user()->can('manage-finance-projects')) {
            return back()->with('error', __('Permission denied'));
        }

        $search = trim((string) $request->query('search', ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = FinanceProject::forCompany()
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('name', 'like', $like)))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'description', 'status', 'taskly_project_id']);
        $taskly = $projects->tasklyOptions();

        return Inertia::render('Account/SystemSetup/FinanceProjects/Index', [
            'projects' => $rows->map(fn ($row) => $row->toArray() + ['taskly_name' => $row->taskly_project_id ? ($taskly[$row->taskly_project_id] ?? null) : null])->values(),
            'tasklyProjects' => collect($taskly)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values(),
            'filters' => ['search' => $search],
        ]);
    }

    public function store(FinanceProjectRequest $request)
    {
        if (!Auth::user()->can('create-finance-projects')) {
            return redirect()->route('account.finance-projects.index')->with('error', __('Permission denied'));
        }

        $validated = $request->validated();
        $project = new FinanceProject([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'taskly_project_id' => $validated['taskly_project_id'] ?? null,
        ]);
        $project->creator_id = Auth::id();
        $project->created_by = creatorId();
        app(AuditTrail::class)->created(fn () => tap($project)->save());

        return redirect()->route('account.finance-projects.index')->with('success', __('The project has been created.'));
    }

    /** C1b (#51): import this company's unlinked Taskly projects; skipped ones are listed with the reason. */
    public function importTaskly(FinanceProjects $projects)
    {
        if (!Auth::user()->can('create-finance-projects')) {
            return redirect()->route('account.finance-projects.index')->with('error', __('Permission denied'));
        }
        if ($projects->tasklyOptions() === []) {
            return back()->with('error', __('Taskly is not available for this company, or it has no projects.'));
        }

        $result = $projects->importTaskly();
        $message = __('Imported :count Taskly projects.', ['count' => count($result['created'])]);
        if ($result['skipped']) {
            $list = collect($result['skipped'])->take(10)->map(fn ($row) => $row['name'].' ('.$row['reason'].')')->implode('; ');
            $more = count($result['skipped']) > 10 ? ' '.__('and :count more', ['count' => count($result['skipped']) - 10]) : '';
            $message .= ' '.__('Skipped :count: :list', ['count' => count($result['skipped']), 'list' => $list.$more]);
        }

        return back()->with($result['created'] ? 'success' : 'error', $message);
    }

    public function update(FinanceProjectRequest $request, FinanceProject $financeProject)
    {
        if (!Auth::user()->can('edit-finance-projects')) {
            return redirect()->route('account.finance-projects.index')->with('error', __('Permission denied'));
        }
        $this->ensureOwnCompany($financeProject);

        $validated = $request->validated();
        $financeProject->code = $validated['code'];
        $financeProject->name = $validated['name'];
        $financeProject->description = $validated['description'] ?? null;
        $financeProject->status = $validated['status'];
        $financeProject->taskly_project_id = $validated['taskly_project_id'] ?? null;
        app(AuditTrail::class)->record($financeProject, 'changed', fn () => $financeProject->save());

        return back()->with('success', __('The project has been updated.'));
    }

    public function destroy(FinanceProject $financeProject)
    {
        if (!Auth::user()->can('delete-finance-projects')) {
            return redirect()->route('account.finance-projects.index')->with('error', __('Permission denied'));
        }
        $this->ensureOwnCompany($financeProject);

        if ($problem = app(DeletionGuard::class)->delete($financeProject)) {
            return back()->with('error', $problem);
        }

        return back()->with('success', __('The project has been deleted.'));
    }

    private function ensureOwnCompany(FinanceProject $project): void
    {
        abort_unless((int) $project->created_by === (int) creatorId(), 404);
    }
}
