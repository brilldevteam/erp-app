<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** One scheduled report email to one recipient for one due date: pending, sending, sent, skipped, retrying or failed. */
class ReportScheduleDelivery extends Model
{
    protected $fillable = ['schedule_id', 'created_by', 'due_date', 'recipient_id', 'status', 'reason', 'attempts', 'sent_at'];

    protected $casts = ['due_date' => 'date', 'sent_at' => 'datetime'];

    public function schedule()
    {
        return $this->belongsTo(ReportSchedule::class, 'schedule_id');
    }
}
