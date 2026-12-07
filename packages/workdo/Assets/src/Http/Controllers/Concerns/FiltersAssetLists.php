<?php

namespace Workdo\Assets\Http\Controllers\Concerns;

/** List sorting and date filters come from the URL: accept only known columns and real dates. */
trait FiltersAssetLists
{
    /** @param array<int|string, mixed> $columns Plain column names, or 'url name' => column or subquery. */
    protected function sortList($query, array $columns)
    {
        $sortable = [];
        foreach ($columns as $key => $column) {
            $sortable[is_int($key) ? $column : $key] = $column;
        }

        $sort = request('sort');
        if (!is_string($sort) || !isset($sortable[$sort])) {
            return $query->latest()->orderByDesc('id');
        }

        // The id tie-breaker keeps pages stable when values are equal (e.g. records imported in the same second).
        $direction = request('direction') === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sortable[$sort], $direction)->orderBy('id', $direction);
    }

    protected function filterDateRange($query, string $column)
    {
        $range = request('date_range');
        if (is_string($range) && preg_match('/^\s*(\d{4})-(\d{2})-(\d{2})\s+-\s+(\d{4})-(\d{2})-(\d{2})\s*$/', $range, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && checkdate((int) $m[5], (int) $m[6], (int) $m[4])) {
            $query->whereBetween($column, ["{$m[1]}-{$m[2]}-{$m[3]}", "{$m[4]}-{$m[5]}-{$m[6]}"]);
        }

        return $query;
    }
}
