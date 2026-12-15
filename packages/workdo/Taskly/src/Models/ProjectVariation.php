<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectVariation extends Model
{
    protected $table = 'project_variations';

    protected $fillable = ['project_id', 'vo_no', 'title', 'notes', 'status', 'total_amount', 'decided_at', 'decided_by', 'creator_id', 'created_by'];
}
