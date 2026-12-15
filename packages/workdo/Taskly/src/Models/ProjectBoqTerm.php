<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectBoqTerm extends Model
{
    protected $table = 'project_boq_terms';

    protected $fillable = ['retention_percent', 'project_id', 'creator_id', 'created_by'];
}
