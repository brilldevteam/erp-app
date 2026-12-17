<?php

namespace App\Services\BulkImport;

use Illuminate\Database\Eloquent\Model;

/** The import of a master record, such as a customer or an account: one row is one record. */
interface MasterRecordDefinition extends EntityDefinition
{
    /** The record of the company that the row would update, or null when the row is new. */
    public function existingRecord(array $row, int $tenantId): ?Model;
}
