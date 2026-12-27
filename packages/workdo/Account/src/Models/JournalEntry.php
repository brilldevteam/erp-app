<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class JournalEntry extends Model
{
    protected $fillable = [
        'journal_number',
        'journal_date',
        'entry_type',
        'reference_type',
        'reference_id',
        'reversal_of_id',
        'reverses_on',
        'reversing_cancelled_at',
        'description',
        'total_debit',
        'total_credit',
        'currency_code',
        'base_currency_code',
        'exchange_rate',
        'foreign_amount',
        'base_amount',
        'status',
        'creator_id',
        'created_by'
    ];

    protected $casts = [
        'journal_date' => 'date',
        'reverses_on' => 'date',
        'reversing_cancelled_at' => 'datetime',
        'approved_at' => 'datetime',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'exchange_rate' => 'decimal:8',
        'foreign_amount' => 'decimal:2',
        'base_amount' => 'decimal:2'
    ];

    public function items(): HasMany
    {
        return $this->hasMany(JournalEntryItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(JournalEntryAttachment::class);
    }

    /** The journal that reverses this one. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** The journal this one reverses. */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function isBalanced(): bool
    {
        return $this->total_debit == $this->total_credit;
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /** Stage C3: who approved this manual journal, when journal approval is on. */
    public function approver()
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    protected static function boot()
    {
        parent::boot();

        // A closed month keeps its figures, whatever code tries to change them.
        static::saving(fn ($journalEntry) => app(\Workdo\Account\Services\PeriodLock::class)->checkJournal($journalEntry));
        static::deleting(fn ($journalEntry) => app(\Workdo\Account\Services\PeriodLock::class)->checkJournal($journalEntry, true));

        static::creating(function ($journalEntry) {
            if (empty($journalEntry->journal_number)) {
                $journalEntry->journal_number = static::generateJournalNumber();
            }
        });
    }

    public static function generateJournalNumber(): string
    {
        // Numbers are unique across all companies, so the sequence is shared by all of them.
        return \App\Support\DocumentNumber::next(static::query(), 'journal_number', 'JE-' . date('Y') . '-', 3);
    }
}
