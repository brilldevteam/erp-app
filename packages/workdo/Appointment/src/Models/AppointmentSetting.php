<?php

namespace Workdo\Appointment\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Auth;

class AppointmentSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'created_by' => 'integer',
        ];
    }

    public static function set($key, $value, $userId = null)
    {
        if ($userId !== null) {
            $createdBy = $userId;
        } elseif (Auth::check()) {
            $createdBy = creatorId();
        } else {
            return null;
        }

        return static::updateOrCreate(
            ['key' => $key, 'created_by' => $createdBy],
            ['value' => $value]
        );
    }

    public static function get($key, $userId = null)
    {
        if ($userId !== null) {
            $createdBy = $userId;
        } elseif (Auth::check()) {
            $createdBy = creatorId();
        } else {
            return null;
        }

        $setting = static::where('key', $key)
            ->where('created_by', $createdBy)
            ->first();

        return $setting ? $setting->value : null;
    }

    public static function getAllByCompany($userId = null)
    {
        if ($userId !== null) {
            $createdBy = $userId;
        } elseif (Auth::check()) {
            $createdBy = creatorId();
        } else {
            return [];
        }

        return static::where('created_by', $createdBy)
            ->pluck('value', 'key')
            ->toArray();
    }
}
