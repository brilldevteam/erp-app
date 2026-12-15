<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectRetentionRelease extends Model
{
    protected $table = 'project_retention_releases';

    protected $fillable = ['project_id', 'release_date', 'amount', 'notes', 'creator_id', 'created_by'];
}
