<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectClaim extends Model
{
    protected $table = 'project_claims';

    protected $casts = ['claim_date' => 'date:Y-m-d', 'certified_at' => 'datetime'];

    protected $fillable = ['project_id', 'claim_no', 'claim_date', 'status', 'retention_percent', 'gross_cumulative', 'previous_cumulative', 'gross_this_claim', 'retention_this_claim', 'net_due', 'notes', 'certified_at', 'certified_by', 'sales_invoice_id', 'creator_id', 'created_by'];
}
