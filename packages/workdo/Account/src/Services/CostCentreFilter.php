<?php

namespace Workdo\Account\Services;

use Illuminate\Database\Query\Builder;

final readonly class CostCentreFilter
{
    public function __construct(public ?int $id = null, public bool $none = false, public bool $invalid = false)
    {
    }

    public function apply(Builder|\Illuminate\Database\Eloquent\Builder $query, string $alias = 'journal_entry_items'): Builder|\Illuminate\Database\Eloquent\Builder
    {
        if ($this->invalid) {
            return $query->whereRaw('1 = 0');
        }

        return $this->none
            ? $query->whereNull($alias.'.cost_centre_id')
            : $query->where($alias.'.cost_centre_id', $this->id);
    }

    public function value(): string
    {
        return $this->none ? 'none' : (string) ($this->id ?? 'invalid');
    }
}
