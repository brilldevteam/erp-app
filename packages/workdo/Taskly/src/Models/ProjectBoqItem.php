<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectBoqItem extends Model
{
    protected $table = 'project_boq_items';

    protected $fillable = ['project_id', 'variation_id', 'kind', 'sort_order', 'code', 'description', 'unit', 'quantity', 'rate', 'creator_id', 'created_by'];
}
