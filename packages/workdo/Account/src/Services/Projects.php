<?php

namespace Workdo\Account\Services;

use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\FinanceProject;

/**
 * Shakir #51 (C1a): which journal lines carry a finance project. Only income and expense accounts do, the same
 * accounts as cost centres (CostCentres::carries). Balance-sheet lines (AR, AP, bank, tax, inventory, GRNI,
 * clearing) never carry one. Posting never reads Taskly.
 */
class Projects
{
    /**
     * The project for a generated journal line: null when there is none or the account does not carry projects.
     * A project of another company is refused. A closed project is kept here, because a draft saved while it was
     * open may still be posted; new assignments are checked by resolve().
     */
    public static function forLine(ChartOfAccount|int $account, ?int $projectId): ?int
    {
        if (!$projectId || !CostCentres::carries($account)) {
            return null;
        }
        self::ownProject($projectId);

        return $projectId;
    }

    /** The project for a line the user typed (manual journal, import): a project on an account that cannot carry one is refused, not dropped. */
    public static function forEnteredLine(ChartOfAccount|int $account, ?int $projectId, string $field = 'project_id'): ?int
    {
        if (!$projectId) {
            return null;
        }
        if (!CostCentres::carries($account)) {
            throw ValidationException::withMessages([$field => __('A project can only be set on an income or expense account.')]);
        }
        self::ownProject($projectId, $field);

        return $projectId;
    }

    /**
     * A project chosen on a form or import. It must belong to the company and be active, unless it is one of the
     * projects the line already had ($keepIds), which a closed project may keep.
     */
    public static function resolve(mixed $requested, array $keepIds = [], string $field = 'project_id'): ?int
    {
        if ($requested === null || $requested === '' || $requested === 'none') {
            return null;
        }
        if (!filter_var($requested, FILTER_VALIDATE_INT)) {
            throw ValidationException::withMessages([$field => __('The selected project is not available.')]);
        }
        $project = FinanceProject::forCompany()->find((int) $requested);
        if (!$project || (!$project->isActive() && !in_array($project->id, array_map('intval', $keepIds), true))) {
            throw ValidationException::withMessages([$field => __('The selected project is not available.')]);
        }

        return $project->id;
    }

    /** Projects for a picker: the active ones, plus the given ones a saved draft line already has. */
    public static function options(array $keepIds = []): array
    {
        $keepIds = array_values(array_unique(array_filter(array_map('intval', $keepIds))));

        return FinanceProject::forCompany()
            ->where(fn ($query) => $query->active()->when($keepIds, fn ($query) => $query->orWhereIn('id', $keepIds)))
            ->orderBy('code')->get(['id', 'code', 'name', 'status'])->toArray();
    }

    private static function ownProject(int $projectId, string $field = 'project_id'): void
    {
        if (!FinanceProject::forCompany()->whereKey($projectId)->exists()) {
            throw ValidationException::withMessages([$field => __('The selected project is not available.')]);
        }
    }
}
