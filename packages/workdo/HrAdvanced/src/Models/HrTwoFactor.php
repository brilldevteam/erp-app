<?php

namespace Workdo\HrAdvanced\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Two-step sign-in record of one user (authenticator app secret and recovery codes, both encrypted at rest). */
class HrTwoFactor extends Model
{
    protected $table = 'hra_two_factor';

    protected $fillable = ['user_id', 'secret', 'recovery_codes', 'confirmed_at', 'last_used_step', 'last_verified_at', 'created_by'];

    protected $hidden = ['secret', 'recovery_codes'];

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'recovery_codes' => 'encrypted:array',
            'confirmed_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
