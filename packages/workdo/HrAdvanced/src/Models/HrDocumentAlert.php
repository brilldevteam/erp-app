<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;

class HrDocumentAlert extends Model
{
    use \Workdo\HrAdvanced\Services\BelongsToCompany;

    protected $table = 'hra_document_alerts';

    protected $fillable = ['document_id', 'employee_id', 'threshold_days', 'recipient_type', 'recipient_user_id', 'sent_at', 'read_at'];

    protected $casts = ['sent_at' => 'datetime', 'read_at' => 'datetime', 'threshold_days' => 'integer'];

    public function document()
    {
        return $this->belongsTo(HrDocument::class, 'document_id');
    }
}
