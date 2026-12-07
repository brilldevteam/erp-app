<?php

namespace Workdo\AIBusinessAdvisor\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiBusinessHealthScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'score',
        'financial_score',
        'team_score',
        'sales_score',
        'project_score',
        'operations_score',
        'trend',
        'raw_metrics',
        'analysis_date',
        'created_by',
    ];

    protected $casts = [
        'score' => 'float',
        'financial_score' => 'float',
        'team_score' => 'float',
        'sales_score' => 'float',
        'project_score' => 'float',
        'operations_score' => 'float',
        'raw_metrics' => 'array',
        'analysis_date' => 'date',
    ];

    public function insights(): HasMany
    {
        return $this->hasMany(AiBusinessInsight::class, 'health_score_id');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(AiBusinessRecommendation::class, 'health_score_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(AiBusinessAlert::class, 'health_score_id');
    }
}
