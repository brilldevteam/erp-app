<?php

namespace Workdo\PettyCashManagement\Models;

use Illuminate\Database\Eloquent\Model;

/** One spending line of a bulk petty cash request (Sithari's review #5). */
class PettyCashRequestLine extends Model
{
    protected $fillable = [
        'request_id',
        'line_no',
        'date',
        'category_id',
        'amount',
        'description',
        'transaction_number',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'date' => 'date:Y-m-d',
            'category_id' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function request()
    {
        return $this->belongsTo(PettyCashRequest::class, 'request_id');
    }

    public function category()
    {
        return $this->belongsTo(PettyCashCategory::class, 'category_id');
    }

    public function attachments()
    {
        return $this->hasMany(PettyCashAttachment::class, 'attachable_id')
            ->where('attachable_type', PettyCashAttachment::LINE)->latest('id');
    }

    public function expense()
    {
        return $this->hasOne(PettyCashExpense::class, 'request_line_id');
    }
}
