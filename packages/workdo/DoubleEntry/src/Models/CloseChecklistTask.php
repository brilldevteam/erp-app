<?php

namespace Workdo\DoubleEntry\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S11 (PROVISIONAL): a month-end close task with its owner. */
class CloseChecklistTask extends Model
{
    protected $fillable = ['name', 'description', 'owner_id', 'due_days', 'sort', 'is_active', 'creator_id', 'created_by'];

    protected $casts = [
        'is_active' => 'boolean',
        'due_days' => 'integer',
        'sort' => 'integer',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function items()
    {
        return $this->hasMany(CloseChecklistItem::class, 'task_id');
    }
}
