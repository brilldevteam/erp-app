<?php

namespace Workdo\HrAdvanced\Services\Forms;

use Illuminate\Support\Facades\DB;

/**
 * Request numbers: PREFIX-YYYY-0001 (at least 4 digits, longer after 9999), one counter per company, prefix and year.
 * One atomic upsert (INSERT ... ON DUPLICATE KEY UPDATE) takes the number and leaves the counter row locked until the outer
 * transaction commits, so two requests never get the same number, even for the very first number of a new year or prefix
 * (a SELECT ... FOR UPDATE on a missing row only takes a gap lock and two first requests could deadlock).
 * Call it inside the transaction that creates the request: a rolled-back request gives its number back (no gaps).
 */
class FormNumberService
{
    public function next(int $companyId, string $prefix, ?int $year = null): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix));
        $year ??= (int) now()->format('Y');

        return DB::transaction(function () use ($companyId, $prefix, $year) {
            $now = now()->format('Y-m-d H:i:s');
            DB::statement(
                'INSERT INTO hra_form_sequences (created_by, creator_id, prefix, year, last_number, created_at, updated_at) VALUES (?, ?, ?, ?, 1, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE last_number = last_number + 1, updated_at = VALUES(updated_at)',
                [$companyId, $companyId, $prefix, $year, $now, $now]
            );
            // The row is now locked by this transaction: this read sees our own increment.
            $number = (int) DB::table('hra_form_sequences')->where('created_by', $companyId)->where('prefix', $prefix)->where('year', $year)->value('last_number');

            return sprintf('%s-%d-%04d', $prefix, $year, $number);
        });
    }
}
