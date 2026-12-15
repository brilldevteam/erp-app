<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectVariationLine extends Model
{
    protected $table = 'project_variation_lines';

    protected $fillable = ['variation_id', 'action', 'boq_item_id', 'applied_boq_item_id', 'code', 'description', 'unit', 'quantity', 'rate', 'amount', 'creator_id', 'created_by'];
}
