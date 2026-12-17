<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * The only way to read the audit trail: list, one record, history, batch, names, filter lists and exports all start
 * from base(), which limits to the company of the user and hides salary records without the payroll permission.
 */
class AuditReportQuery
{
    public const PER_PAGE = 50;

    public const EXPORT_LIMIT = 5000;

    private const EXPORT_BLOCK = 500;

    private const LIST_COLUMNS = ['id', 'user_id', 'user_name', 'impersonator_id', 'document_type', 'document_id', 'document_number', 'action',
        'source', 'batch_id', 'is_restricted', 'created_at'];

    private int $companyId;

    public function __construct(private User $user, private AuditLabels $labels = new AuditLabels())
    {
        if (!$user->can('view-audit-trail')) {
            throw new AuthorizationException(__('Permission denied'));
        }
        $this->companyId = (int) (in_array($user->type, ['company', 'superadmin'], true) ? $user->id : $user->created_by);
    }

    /** Not manage-any-payrolls: every company's default staff role has that one, for the list without the salaries. */
    public function seesSalaries(): bool
    {
        return $this->user->can('view-any-payrolls');
    }

    /** $filters: from, to (dates), user_id, type, action, number (any part of it), source. */
    public function page(array $filters, int $page = 1): LengthAwarePaginator
    {
        return $this->filtered($filters)->paginate(self::PER_PAGE, self::LIST_COLUMNS, 'page', $page);
    }

    /** One record with its values, or null when the user may not see it. */
    public function find(int $id): ?AuditLog
    {
        return $this->base()->whereKey($id)->first();
    }

    /** All records of one document, also of a deleted one. */
    public function history(string $type, int $documentId, int $page = 1): LengthAwarePaginator
    {
        return $this->sorted($this->base()->where('document_type', $type)->where('document_id', $documentId))
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);
    }

    /** All records of one request or import. */
    public function batch(string $batchId, int $page = 1): LengthAwarePaginator
    {
        return $this->sorted($this->base()->where('batch_id', $batchId))->paginate(self::PER_PAGE, self::LIST_COLUMNS, 'page', $page);
    }

    /** The newest records with their values, read in blocks, at most EXPORT_LIMIT. */
    public function export(array $filters): LazyCollection
    {
        return LazyCollection::make(function () use ($filters) {
            // Ids first: sorting the rows with their values is slow, and a record written meanwhile cannot move the blocks.
            $ids = $this->filtered($filters)->limit(self::EXPORT_LIMIT)->pluck('id');
            foreach ($ids->chunk(self::EXPORT_BLOCK) as $block) {
                foreach ($this->sorted($this->base()->whereKey($block->all()))->get() as $row) {
                    yield $row;
                }
            }
        });
    }

    public function exceedsExportLimit(array $filters): bool
    {
        return $this->filtered($filters)->offset(self::EXPORT_LIMIT)->limit(1)->get(['id'])->isNotEmpty();
    }

    /** The stored names of a record. A record from before names were stored gets the names of today. */
    public function names(AuditLog $log): array
    {
        return $log->labels ?? $this->labels->find($log->document_type, $this->companyId, $log->old_values ?? [], $log->new_values ?? []);
    }

    /** The users in the trail, for the filter: id => name. */
    public function users(): Collection
    {
        // All user ids come fast from the index; then one visible record for each, with the latest name.
        return AuditLog::withRestricted()->where('company_id', $this->companyId)->whereNotNull('user_id')->distinct()->pluck('user_id')
            ->mapWithKeys(fn ($id) => [$id => $this->sorted($this->base()->where('user_id', $id))->value('user_name')])
            ->filter()->sort();
    }

    /** The document types in the trail, for the filter. */
    public function types(): Collection
    {
        return $this->base()->distinct()->orderBy('document_type')->pluck('document_type');
    }

    private function base(): Builder
    {
        return ($this->seesSalaries() ? AuditLog::withRestricted() : AuditLog::query())->where('company_id', $this->companyId);
    }

    private function filtered(array $filters): Builder
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $query = $this->base();
        foreach (['user_id' => 'user_id', 'type' => 'document_type', 'action' => 'action', 'source' => 'source'] as $filter => $column) {
            $query->when(isset($filters[$filter]), fn ($rows) => $rows->where($column, $filters[$filter]));
        }

        return $this->sorted($query
            ->when(isset($filters['from']), fn ($rows) => $rows->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay()))
            ->when(isset($filters['to']), fn ($rows) => $rows->where('created_at', '<', Carbon::parse($filters['to'])->addDay()->startOfDay()))
            ->when(isset($filters['number']), fn ($rows) => $rows->where('document_number', 'like', '%'.addcslashes($filters['number'], '%_\\').'%')));
    }

    private function sorted(Builder $query): Builder
    {
        return $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
