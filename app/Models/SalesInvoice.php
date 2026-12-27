<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesInvoice extends Model
{
    // Finance phase 2 E2a: the contact's group-company tag is kept on the document when it is posted.
    use \App\Models\Concerns\SnapshotsCounterparty;

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Account\Models\CostCentre::class);
    }

    protected $fillable = [
        'quotation_id',
        'salesperson_id',
        'currency_code',
        'base_currency_code',
        'exchange_rate',
        'base_amount',
        'document_template_id',
        'invoice_number',
        'sales_order_reference',
        'invoice_date',
        'due_date',
        'customer_id',
        'warehouse_id',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'paid_amount',
        'balance_amount',
        'status',
        'type',
        'revenue_account_id',
        'cost_centre_id',
        'payment_terms',
        'subject',
        'notes',
        'creator_id',
        'created_by'
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_amount' => 'decimal:2',
        'written_off_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:8',
        'base_amount' => 'decimal:2'
    ];

    public const RECEIVABLE_STATUSES = ['posted', 'partial', 'overdue'];

    protected $appends = ['display_status'];

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class, 'invoice_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Quotation\Models\QuotationSalesperson::class, 'salesperson_id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(
            \Workdo\Quotation\Models\SalesQuotation::class,
            'quotation_id'
        );
    }

    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Account\Models\ChartOfAccount::class, 'revenue_account_id');
    }

    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }

    public function customerDetails(): BelongsTo
    {
        return $this->belongsTo(\Workdo\Account\Models\Customer::class, 'customer_id', 'user_id');
    }

    public function paymentAllocations(): HasMany
    {
        return $this->hasMany(\Workdo\Account\Models\CustomerPaymentAllocation::class, 'invoice_id');
    }

    public function salesReturns(): HasMany
    {
        return $this->hasMany(SalesInvoiceReturn::class, 'original_invoice_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(InvoiceStatusHistory::class, 'document_id')
            ->where('document_type', 'sales_invoice')
            ->latest();
    }

    /** Set when the invoice was cancelled with a credit note for its full amount. */
    public function cancellation(): HasOne
    {
        return $this->hasOne(InvoiceStatusHistory::class, 'document_id')
            ->where('document_type', 'sales_invoice')
            ->where('action', 'cancelled');
    }

    public function isOverdue(): bool
    {
        return $this->due_date < now() && $this->status !== 'paid';
    }

    /** Issued, still has money owing, and past its due date. Drafts are not owed yet. */
    public function scopeOverdueReceivable($query)
    {
        return $query->whereIn('status', self::RECEIVABLE_STATUSES)
            ->where('balance_amount', '>', 0)
            ->whereDate('due_date', '<', today());
    }

    public function isOverdueReceivable(): bool
    {
        return in_array($this->status, self::RECEIVABLE_STATUSES, true)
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
        return \App\Support\DocumentNumber::next(static::where('created_by', creatorId()), 'invoice_number', 'SI-' . date('Y') . '-' . date('m') . '-', 3);
    }

    public function counterpartySide(): string
    {
        return 'customer';
    }
}
