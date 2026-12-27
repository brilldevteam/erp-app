<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S12 (PROVISIONAL): a scheduled report email. Sent by finance:send-report-schedules only while switched on. */
class ReportSchedule extends Model
{
    public const PERIODS = [
        'previous_month' => 'Previous month',
        'month_to_date' => 'Month to date',
        'previous_week' => 'Previous week (Monday to Sunday)',
        'year_to_date' => 'Year to date',
        'run_date' => 'As of the run date',
    ];

    public const FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'];

    protected $fillable = ['name', 'report', 'period', 'frequency', 'run_day', 'recipient_ids', 'is_active', 'creator_id', 'created_by'];

    protected $casts = [
        'recipient_ids' => 'array',
        'is_active' => 'boolean',
        'run_day' => 'integer',
    ];
}
