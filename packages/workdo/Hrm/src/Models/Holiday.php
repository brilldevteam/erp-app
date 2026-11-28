<?php

namespace Workdo\Hrm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;


class Holiday extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'start_date',
        'end_date',
        'holiday_type_id',
        'description',
        'is_paid',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            // Sent to the browser as plain "Y-m-d": a UTC timestamp made the edit form save the day before.
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'holiday_type_id' => 'integer',
            'is_paid' => 'boolean',
        ];
    }

    public function holidayType()
    {
        return $this->belongsTo(HolidayType::class, 'holiday_type_id');
    }
}