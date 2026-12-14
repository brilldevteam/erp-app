<?php

namespace Workdo\PettyCashManagement\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;

class PettyCashRequest extends Model
{
    use HasFactory, OpenToPerson;

    public const PERMISSION = 'petty-cash-requests';

    // Status values. 0/1/2 are the original ones and keep their meaning for every old request.
    // 3 and 4 are only used by bulk requests (Sithari's review #5).
    public const PENDING = '0';
    public const APPROVED = '1';
    public const REJECTED = '2';
    public const DRAFT = '3';
    public const RETURNED = '4';

    protected $fillable = [
        'request_number',
        'user_id',
        'categorie_id',
        'requested_amount',
        'request_date',
        'status',
        'remarks',
        'approved_at',
        'approved_by',
        'approved_amount',
        'rejection_reason',
        'is_bulk',
        'return_reason',
        'created_by',
        'creator_id',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'categorie_id' => 'integer',
            'requested_amount' => 'decimal:2',
            'request_date' => 'date:Y-m-d',
            'approved_at' => 'datetime',
            'approved_by' => 'integer',
            'approved_amount' => 'decimal:2',
            'is_bulk' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function category()
    {
        return $this->belongsTo(PettyCashCategory::class, 'categorie_id');
    }

    public function lines()
    {
        return $this->hasMany(PettyCashRequestLine::class, 'request_id')->orderBy('line_no');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function attachments()
    {
        return $this->hasMany(PettyCashAttachment::class, 'attachable_id')
            ->where('attachable_type', PettyCashAttachment::REQUEST)->latest('id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($request) {
            if (empty($request->request_number)) {
                $request->request_number = static::generateRequestNumber();
            }
        });
    }

    public static function generateRequestNumber(): string
    {
        return \App\Support\DocumentNumber::next(static::where('created_by', creatorId()), 'request_number', 'Req-' . date('Y') . '-' . date('m') . '-', 3);
    }
}
