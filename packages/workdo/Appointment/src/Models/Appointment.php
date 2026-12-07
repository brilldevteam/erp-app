<?php

namespace Workdo\Appointment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Crypt;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'appointment_name',
        'appointment_type',
        'week_day',
        'duration',
        'phone_enabled',
        'question_ids',
        'enabled',
        'creator_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'appointment_type' => 'string',
            'week_day'         => 'array',
            'duration'         => 'integer',
            'phone_enabled'    => 'boolean',
            'question_ids'     => 'array',
            'enabled'          => 'boolean'
        ];
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class);
    }

    public function getEncryptedId()
    {
        return Crypt::encrypt($this->id);
    }

    public static function findByEncryptedId($encryptedId)
    {
        try {
            $id = Crypt::decrypt($encryptedId);
            return static::find($id);
        } catch (\Exception $e) {
            return null;
        }
    }
}
