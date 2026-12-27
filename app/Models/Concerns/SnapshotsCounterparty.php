<?php

namespace App\Models\Concerns;

use Workdo\Account\Services\Intercompany;

/**
 * Finance phase 2 E2a (Shakir #9): when a document leaves draft (posted or approved), or is created already posted,
 * the contact's group-company tag is copied to `counterparty_company_id`, so later contact edits cannot reclassify it.
 * A repost after a revert copies the tag again. Nothing happens while the column does not exist.
 */
trait SnapshotsCounterparty
{
    public static function bootSnapshotsCounterparty(): void
    {
        static::creating(function ($model) {
            if (!in_array((string) $model->status, ['', 'draft', 'cancelled'], true)) {
                $model->snapshotCounterparty();
            }
        });
        static::updating(function ($model) {
            if ($model->isDirty('status') && $model->getOriginal('status') === 'draft' && !in_array((string) $model->status, ['draft', 'cancelled'], true)) {
                $model->snapshotCounterparty();
            }
        });
    }

    public function snapshotCounterparty(): void
    {
        if (!Intercompany::columnReady($this->getTable())) {
            return;
        }
        $this->counterparty_company_id = Intercompany::contactTag($this->counterpartySide(), (int) $this->{$this->counterpartySide() === 'customer' ? 'customer_id' : 'vendor_id'}, (int) $this->created_by);
    }

    /** "customer" for sales invoices and credit notes, "vendor" for bills and debit notes. */
    abstract public function counterpartySide(): string;
}
