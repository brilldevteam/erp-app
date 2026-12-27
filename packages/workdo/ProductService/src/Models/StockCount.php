<?php

namespace Workdo\ProductService\Models;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;

/** A stock count of one warehouse (Shakir Part C stage C4, provisional). */
class StockCount extends Model
{
    protected $guarded = [];

    /** D4b: data values with the Zoho names shown to users. */
    public const STATUS_LABELS = ['draft' => 'Yet to start', 'counting' => 'Counting', 'submitted' => 'Pending approval', 'approved' => 'Completed', 'reversed' => 'Reversed', 'cancelled' => 'Cancelled'];
    protected $casts = ['count_date' => 'date:Y-m-d', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'reversed_at' => 'datetime', 'cancelled_at' => 'datetime', 'submitters' => 'array'];

    public function lines() { return $this->hasMany(StockCountLine::class); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
