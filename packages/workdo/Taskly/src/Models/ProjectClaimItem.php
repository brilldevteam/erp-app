<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectClaimItem extends Model
{
    protected $table = 'project_claim_items';

    protected $fillable = ['claim_id', 'boq_item_id', 'contract_amount', 'cumulative_percent', 'cumulative_amount', 'previous_amount', 'this_amount', 'creator_id', 'created_by'];
}
