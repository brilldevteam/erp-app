<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S3 (PROVISIONAL): an accountant's review of a flagged FX revaluation document. */
class FxRevaluationReview extends Model
{
    protected $fillable = ['document_type', 'document_id', 'document_number', 'fingerprint', 'snapshot', 'reason', 'creator_id', 'created_by'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
