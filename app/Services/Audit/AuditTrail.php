<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Runs a change to a document and writes its audit record in the same transaction:
 * both are saved or neither is. Registered as scoped, so one request or job has one batch id.
 */
class AuditTrail
{
    /** Stored in place of a value that must never be in the trail. */
    public const HIDDEN = '(hidden)';

    private string $batchId;

    private ?string $source = null;

    /** Documents whose change is being recorded now. */
    private array $open = [];

    public function __construct(private AuditLabels $labels = new AuditLabels())
    {
        $this->batchId = (string) Str::uuid();
    }

    /**
     * Record a change to an existing document. The document is read and locked first. With $status, $work runs only
     * while the locked document still has that status; otherwise false is returned and nothing is done.
     * Nothing is recorded when nothing changed. A change inside another change of the same document belongs to the
     * outer one and gets no record of its own. Use $attempts above 1 only when $work loads its own models, because
     * a second try must not continue with models the first try has changed.
     */
    public function record(Model $document, string $action, Closure $work, ?string $status = null, int $attempts = 1): mixed
    {
        AuditDocuments::for($document);
        $key = $document::class.':'.$document->getKey();
        if (isset($this->open[$key])) {
            return $work();
        }

        $this->open[$key] = true;
        try {
            return DB::transaction(function () use ($document, $action, $work, $status) {
                $before = $this->snapshot($document, true);
                if ($status !== null && ($before['status'] ?? null) !== $status) {
                    return false;
                }
                $result = $work();
                $this->writeDifference($document, $action, $before, $this->snapshot($document));

                return $result;
            }, $attempts);
        } finally {
            unset($this->open[$key]);
        }
    }

    /** Record a new document. $work creates it with all its lines and returns the model. */
    public function created(Closure $work, string $action = 'created', int $attempts = 1): Model
    {
        return DB::transaction(function () use ($work, $action) {
            $document = $work();
            if (!$document instanceof Model || !$document->exists) {
                throw new \LogicException('The work of a created document must return the saved document.');
            }
            $after = $this->snapshot($document) ?? throw new \LogicException('The created document was not found.');
            $this->write($document, $action, $after, [], $after['values']);

            return $document;
        }, $attempts);
    }

    /**
     * Record what $work does to other documents: one record for each of $documents that it changes ("changed") or that is
     * gone afterwards ("deleted"). For rows that the database itself changes or deletes along with a parent.
     */
    public function affecting(iterable $documents, Closure $work): mixed
    {
        return DB::transaction(function () use ($documents, $work) {
            $before = [];
            foreach ($documents as $document) {
                $before[] = [$document, $this->snapshot($document, true)];
            }
            $result = $work();
            foreach ($before as [$document, $old]) {
                $new = $this->snapshot($document);
                $this->writeDifference($document, $new ? 'changed' : 'deleted', $old, $new);
            }

            return $result;
        });
    }

    /**
     * One record for a bulk run, when a record for each document would be too many. $values says what the run did.
     * Call it inside the transaction of the run. Set $restricted when it tells something about salaries. $user is needed only when nobody is signed in, as in a queued job.
     */
    public function summary(string $type, int $companyId, int $id, ?string $number, string $action, array $values, ?User $user = null, bool $restricted = false): void
    {
        if (!$companyId) {
            throw new \LogicException('An audit record needs a company.');
        }
        $this->insert([
            'company_id' => $companyId,
            'document_type' => $type,
            'document_id' => $id,
            'document_number' => $number,
            'action' => $action,
            'new_values' => $values,
            'labels' => $this->labels->find($type, $companyId, $values) ?: null,
            'is_restricted' => $restricted,
        ], Auth::user() ?? $user);
    }

    /** Label everything recorded inside $work, for example 'import'. */
    public function withSource(string $source, Closure $work): mixed
    {
        $previous = $this->source;
        $this->source = $source;
        try {
            return $work();
        } finally {
            $this->source = $previous;
        }
    }

    public function batchId(): string
    {
        return $this->batchId;
    }

    /**
     * The document as it is in the database now, or null when it does not exist.
     * With $lock every read is a locking read. A plain read here would fix what the transaction can see
     * before $work takes its own locks, and $work could then decide on old data.
     */
    private function snapshot(Model $document, bool $lock = false): ?array
    {
        $definition = AuditDocuments::for($document);
        $current = $document->newQueryWithoutScopes()->whereKey($document->getKey())
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        // A document with soft deletes stays in its table, but for the people it is gone.
        if (!$current || (method_exists($current, 'trashed') && $current->trashed())) {
            return null;
        }

        $row = $current->getRawOriginal();
        $values = $this->pick($row, [...$definition['fields'], ...$definition['masked'], ...$definition['hidden']]);
        foreach ($definition['lines'] as $relation => $fields) {
            $query = $current->{$relation}();
            $values[$relation] = $query->orderBy($query->getRelated()->getQualifiedKeyName())
                ->when($lock, fn ($lines) => $lines->lockForUpdate())->get()
                ->map(fn (Model $line) => $this->pick($line->getRawOriginal(), $fields))->values()->all();
        }
        foreach ($definition['sets'] as $relation => $column) {
            // Roles and permissions are shared by many documents, so they are read with a shared lock.
            $values[$relation] = $current->{$relation}()->when($lock, fn ($set) => $set->sharedLock())->get()->pluck($column)->sort()->values()->all();
        }
        $number = $definition['number'] ? $row[$definition['number']] : null;
        if ($definition['person']) {
            $number = mb_substr(trim($number.' '.$current->{$definition['person']}?->name), 0, 255) ?: null;
        }

        return [
            'company' => $row[$definition['company']] ?? null,
            'status' => $row['status'] ?? null,
            'number' => $number,
            'values' => $values,
        ];
    }

    private function pick(array $row, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $row)) {
                throw new \LogicException("The audit field {$field} does not exist.");
            }
            $values[$field] = $row[$field];
        }

        return $values;
    }

    private function writeDifference(Model $document, string $action, ?array $before, ?array $after): void
    {
        [$old, $new] = $this->difference($before, $after, array_keys(AuditDocuments::for($document)['sets']));
        if ($old !== [] || $new !== []) {
            $this->write($document, $action, $before ?? $after, $old, $new);
        }
    }

    /**
     * Only what differs. A deleted document keeps all its old values; changed lines are kept as whole lists. Of a
     * changed set only the members are kept that were removed (old) and added (new).
     */
    private function difference(?array $before, ?array $after, array $sets): array
    {
        $old = $before['values'] ?? [];
        $new = $after['values'] ?? [];
        if (!$before || !$after) {
            return [$old, $new];
        }
        $changed = array_filter(array_keys($new), fn ($field) => $old[$field] !== $new[$field]);

        foreach (array_intersect($sets, $changed) as $set) {
            [$old[$set], $new[$set]] = [array_values(array_diff($old[$set], $new[$set])), array_values(array_diff($new[$set], $old[$set]))];
        }

        return [array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed))];
    }

    private function write(Model $document, string $action, array $snapshot, array $old, array $new): void
    {
        if (!$snapshot['company']) {
            throw new \LogicException('An audit record needs the company of the document.');
        }
        $definition = AuditDocuments::for($document);
        $old = $this->withoutSecrets($old, $definition);
        $new = $this->withoutSecrets($new, $definition);

        $this->insert([
            'company_id' => $snapshot['company'],
            'document_type' => $definition['type'],
            'document_id' => $document->getKey(),
            'document_number' => $snapshot['number'],
            'action' => $action,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'labels' => $this->labels->find($definition['type'], (int) $snapshot['company'], $old, $new) ?: null,
            'is_restricted' => $definition['restricted'],
        ], Auth::user());
    }

    /**
     * Called after the comparison, so a change is recorded even when both sides look the same:
     * a masked or hidden field in a "changed" record means that it was changed.
     */
    private function withoutSecrets(array $values, array $definition): array
    {
        foreach (array_intersect($definition['hidden'], array_keys($values)) as $field) {
            $values[$field] = (string) $values[$field] === '' ? null : self::HIDDEN;
        }
        foreach (array_intersect($definition['masked'], array_keys($values)) as $field) {
            $value = (string) $values[$field];
            $values[$field] = $value === '' ? null : '****'.(mb_strlen($value) > 4 ? mb_substr($value, -4) : '');
        }

        return $values;
    }

    private function insert(array $record, ?User $user): void
    {
        $request = request();

        AuditLog::create($record + [
            'user_id' => $user?->id,
            'user_name' => $user?->name,
            'impersonator_id' => $request->hasSession() ? $request->session()->get('impersonator_id') : null,
            'source' => $this->source ?? $this->detectSource(),
            'batch_id' => $this->batchId,
        ]);
    }

    private function detectSource(): string
    {
        if (!request()->route()) {
            return 'system';
        }

        return request()->is('api/*') ? 'api' : 'screen';
    }
}
