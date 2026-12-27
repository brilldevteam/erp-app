<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseInvoice extends Model
{
    // Finance phase 2 E2a: the contact's group-company tag is kept on the document when it is posted.
    use \App\Models\Concerns\SnapshotsCounterparty;

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Account\Models\CostCentre::class);
    }

    protected $fillable = [
        'invoice_number',
        'supplier_invoice_number',
        'purchase_order_number',
        'purchase_order_reference',
        'currency_code',
        'base_currency_code',
        'exchange_rate',
        'base_amount',
        'invoice_date',
        'due_date',
        'vendor_id',
        'project_contract_id',
        'cost_centre_id',
        'warehouse_id',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'paid_amount',
        'debit_note_applied',
        'balance_amount',
        'status',
        'payment_terms',
        'notes',
        'creator_id',
        'created_by'
    ];

    protected $casts = [
        'invoice_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'debit_note_applied' => 'decimal:2',
        'balance_amount' => 'decimal:2'
        ,'exchange_rate' => 'decimal:8',
        'base_amount' => 'decimal:2'
    ];

    public const PAYABLE_STATUSES = ['posted', 'partial', 'overdue'];

    protected $appends = ['display_status'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class, 'invoice_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendor_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function vendorDetails(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Account\Models\Vendor::class, 'vendor_id', 'user_id');
    }

    public function projectContract(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Taskly\Models\ProjectContract::class);
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(\Workdo\Account\Models\VendorPaymentAllocation::class, 'invoice_id');
    }

    public function purchaseReturns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class, 'original_invoice_id');
    }

    /** Set when the bill was cancelled with a debit note for its full amount. */
    public function cancellation(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InvoiceStatusHistory::class, 'document_id')
            ->where('document_type', 'purchase_invoice')
            ->where('action', 'cancelled');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(InvoiceStatusHistory::class, 'document_id')
            ->where('document_type', 'purchase_invoice')
            ->latest();
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceAttachment::class);
    }

    public function isOverdue(): bool
    {
        return $this->due_date < now() && $this->status !== 'paid';
    }

    /** Issued, still has money owing, and past its due date. Drafts are not owed yet. */
    public function scopeOverduePayable($query)
    {
        return $query->whereIn('status', self::PAYABLE_STATUSES)
            ->where('balance_amount', '>', 0)
            ->whereDate('due_date', '<', today());
    }

    public function isOverduePayable(): bool
    {
        return in_array($this->status, self::PAYABLE_STATUSES, true)
            && (float) $this->balance_amount > 0
            && $this->due_date?->lt(today());
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->isOverdue()) {
            return 'overdue';
        }
        return $this->status;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = static::generateInvoiceNumber();
            }
        });
    }

    public static function generateInvoiceNumber(): string
    {
        return \App\Support\DocumentNumber::next(static::where('created_by', creatorId()), 'invoice_number', 'PI-' . date('Y') . '-' . date('m') . '-', 3);
    }

    public function counterpartySide(): string
    {
        return 'vendor';
    }
}
