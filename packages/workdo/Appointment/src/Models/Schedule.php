<?php

namespace Workdo\Appointment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Schedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'unique_id',
        'user_id',
        'name',
        'email',
        'phone',
        'date',
        'start_time',
        'end_time',
        'appointment_id',
        'questions',
        'cancel_description',
        'status',
        'creator_id',
        'created_by'
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function callbacks(): HasMany
    {
        return $this->hasMany(AppointmentCallback::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
