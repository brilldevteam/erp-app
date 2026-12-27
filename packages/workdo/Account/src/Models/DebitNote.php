<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;

class DebitNote extends Model
{
    // Finance phase 2 E2a: the contact's group-company tag is kept on the document when it is posted.
    use \App\Models\Concerns\SnapshotsCounterparty;

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class);
    }

    protected $fillable = [
        'debit_note_number',
        'debit_note_date',
        'vendor_id',
        'invoice_id',
        'cost_centre_id',
        'return_id',
        'reason',
        'status',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'applied_amount',
        'balance_amount',
        'currency_code',
        'base_currency_code',
        'exchange_rate',
        'base_amount',
        'notes',
        'approved_by',
        'creator_id',
        'created_by'
    ];

    protected $casts = [
        'debit_note_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'applied_amount' => 'decimal:2',
        'balance_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:8',
        'base_amount' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(DebitNoteItem::class, 'debit_note_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function vendorDetails(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'user_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'invoice_id');
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class, 'return_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(DebitNoteApplication::class, 'debit_note_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($debitNote) {
            if (empty($debitNote->debit_note_number)) {
                $debitNote->debit_note_number = static::generateDebitNoteNumber();
            }
            if (empty($debitNote->debit_note_date)) {
                $debitNote->debit_note_date = now();
            }
        });
    }

    public static function generateDebitNoteNumber(): string
    {
        // Each company has its own sequence, but the column is unique across all companies.
        return \App\Support\DocumentNumber::next(static::where('created_by', creatorId()), 'debit_note_number', 'DN-' . date('Y') . '-' . date('m') . '-', 3, static::query());
    }

    public function counterpartySide(): string
    {
        return 'vendor';
    }
}
