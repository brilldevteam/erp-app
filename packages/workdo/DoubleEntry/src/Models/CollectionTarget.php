<?php

namespace Workdo\DoubleEntry\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A monthly collection target (company currency) for one responsible user. Finance phase 2, stage C4. */
class CollectionTarget extends Model
{
    protected $fillable = ['created_by', 'user_id', 'month', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
