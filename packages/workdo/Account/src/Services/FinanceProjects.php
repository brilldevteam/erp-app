<?php

namespace Workdo\Account\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Finance project helpers. Posting never reads Taskly; Taskly is only offered as an optional link. */
class FinanceProjects
{
    /** Taskly projects of this company, id => name; empty when Taskly is not available for the company. */
    public function tasklyOptions(?int $companyId = null): array
    {
        $companyId ??= (int) creatorId();
        if (!Schema::hasTable('projects') || !function_exists('Module_is_active') || !Module_is_active('Taskly', $companyId)) {
            return [];
        }

        return DB::table('projects')->where('created_by', $companyId)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * C1b (#51): create a finance project for each of this company's Taskly projects not linked yet.
     * The code is TSK-<Taskly id>. Nothing is linked by name: a Taskly project already linked, or whose
     * code is already used by a finance project, is skipped and reported with the reason.
     *
     * @return array{created: list<string>, skipped: list<array{name: string, reason: string}>}
     */
    public function importTaskly(): array
    {
        $companyId = (int) creatorId();
        $taskly = $this->tasklyOptions($companyId);
        $created = [];
        $skipped = [];
        DB::transaction(function () use ($taskly, $companyId, &$created, &$skipped) {
            $existing = \Workdo\Account\Models\FinanceProject::forCompany()->lockForUpdate()->get(['code', 'taskly_project_id']);
            $linked = $existing->whereNotNull('taskly_project_id')->pluck('code', 'taskly_project_id');
            $codes = $existing->pluck('code')->map(fn ($code) => mb_strtolower((string) $code))->flip();
            foreach ($taskly as $id => $name) {
                $code = 'TSK-'.$id;
                if (isset($linked[$id])) {
                    $skipped[] = ['name' => (string) $name, 'reason' => __('already linked to :code', ['code' => $linked[$id]])];
                    continue;
                }
                if (isset($codes[mb_strtolower($code)])) {
                    $skipped[] = ['name' => (string) $name, 'reason' => __('the code :code is already used', ['code' => $code])];
                    continue;
                }
                $project = new \Workdo\Account\Models\FinanceProject(['code' => $code, 'name' => mb_substr(trim((string) $name) ?: $code, 0, 120),
                    'description' => null, 'status' => 'active', 'taskly_project_id' => (int) $id]);
                $project->creator_id = \Illuminate\Support\Facades\Auth::id();
                $project->created_by = $companyId;
                app(\App\Services\Audit\AuditTrail::class)->created(fn () => tap($project)->save());
                $created[] = $code;
            }
        });

        return ['created' => $created, 'skipped' => $skipped];
    }
}
