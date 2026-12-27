<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;

class HrUserEstablishment extends Model
{
    use \Workdo\HrAdvanced\Services\BelongsToCompany;

    protected $table = 'hra_user_establishments';

    protected $fillable = ['user_id', 'establishment_id'];
}
