<?php

namespace Workdo\Pos\Models;

use Illuminate\Database\Eloquent\Model;

class PosTable extends Model
{
    protected $fillable = ['name', 'seats', 'is_active', 'creator_id', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'seats' => 'integer'];
    }
}
