<?php

namespace Workdo\Appointment\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppointmentHour extends Model
{
    use HasFactory;

    protected $fillable = [
        'day_name',
        'start_time',
        'end_time',
        'day_off',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'day_off' => 'boolean',
        ];
    }
}
