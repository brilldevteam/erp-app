<?php

namespace Workdo\AIBusinessAdvisor\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Workdo\AIBusinessAdvisor\Models\AiBusinessAlert;
use Workdo\AIBusinessAdvisor\Models\AiBusinessHealthScore;
use Workdo\AIBusinessAdvisor\Models\AiBusinessInsight;
use Workdo\AIBusinessAdvisor\Models\AiBusinessRecommendation;

/**
 * One analysis for one company. Used by the daily command and the Refresh button.
 * The company pays for the AI call, so a company is analysed only when it has this
 * add-on, at most once a day, and with a limit on failed attempts.
 */
class AdvisorRunService
{
    public const DONE = 'done';
    public const ALREADY_DONE = 'already_done';
    public const DISABLED = 'disabled';
    public const NO_ACCESS = 'no_access';
    public const NOT_CONFIGURED = 'not_configured';
    public const BUSY = 'busy';
    public const TOO_MANY_ATTEMPTS = 'too_many_attempts';
    public const FAILED = 'failed';

    private const MAX_FAILED_ATTEMPTS_PER_DAY = 3;

    public function __construct(
        private DataAggregationService $aggregator,
        private HealthScoreService $scorer,
        private AIAnalysisService $ai
    ) {
    }

    public static function enabled(): bool
    {
        return (getAdminAllSetting()['ai_advisor_enabled'] ?? 'off') === 'on';
    }

    public function run(int $companyId): string
    {
        if (!self::enabled()) {
            return self::DISABLED;
        }

        $company = User::where('type', 'company')->where('is_disable', 0)->find($companyId);
        $planExpired = $company && $company->plan_expire_date && now()->gt($company->plan_expire_date);
        if (!$company || $planExpired || empty($company->active_plan) || !Module_is_active('AIBusinessAdvisor', $companyId)) {
            return self::NO_ACCESS;
        }

        foreach (['ai_agent_provider', 'ai_agent_model', 'ai_agent_api_key'] as $key) {
            if (blank(company_setting($key, $companyId))) {
                return self::NOT_CONFIGURED;
            }
        }

        // Two clicks (or a click during the daily run) must not pay for two AI calls.
        $lock = Cache::lock("ai-advisor-run-{$companyId}", 300);
        if (!$lock->get()) {
            return self::BUSY;
        }

        $attemptsKey = "ai-advisor-failed-{$companyId}-" . today()->toDateString();

        try {
            if (AiBusinessHealthScore::where('created_by', $companyId)->whereDate('analysis_date', today())->exists()) {
                return self::ALREADY_DONE;
            }

            if ((int) Cache::get($attemptsKey, 0) >= self::MAX_FAILED_ATTEMPTS_PER_DAY) {
                return self::TOO_MANY_ATTEMPTS;
            }

            $metrics = $this->aggregator->getAllMetrics($companyId);
            $scores = $this->scorer->calculate($metrics);
            $result = $this->clean($this->ai->analyze($metrics, $scores, $companyId));

            DB::transaction(fn () => $this->save($companyId, $metrics, $scores, $result));

            return self::DONE;
        } catch (\Throwable $e) {
            Cache::put($attemptsKey, (int) Cache::get($attemptsKey, 0) + 1, now()->addDay());
            Log::error('AIBusinessAdvisor: analysis failed', [
                'company_id' => $companyId,
                'error' => Str::limit($e->getMessage(), 300),
            ]);

            return self::FAILED;
        } finally {
            $lock->release();
        }
    }

    /**
     * The AI answer is untrusted: keep only complete items with allowed values.
     */
    private function clean(array $result): array
    {
        $modules = ['account', 'hrm', 'sales', 'projects', 'pos', 'inventory'];
        $items = fn (string $key) => array_slice(array_values(array_filter(
            is_array($result[$key] ?? null) ? $result[$key] : [],
            'is_array'
        )), 0, 10);
        $text = fn ($value, int $max) => is_scalar($value) ? Str::limit(trim((string) $value), $max - 3) : '';
        $oneOf = function ($value, array $allowed, string $default) {
            $value = is_string($value) ? strtolower(trim($value)) : '';

            return in_array($value, $allowed, true) ? $value : $default;
        };

        $clean = ['insights' => [], 'recommendations' => [], 'alerts' => []];

        foreach ($items('insights') as $item) {
            $row = [
                'title' => $text($item['title'] ?? null, 255),
                'description' => $text($item['description'] ?? null, 2000),
                'severity' => $oneOf($item['severity'] ?? null, ['positive', 'info', 'warning', 'critical'], 'info'),
                'module' => $oneOf($item['module'] ?? null, $modules, 'general'),
            ];
            if ($row['title'] !== '' && $row['description'] !== '') {
                $clean['insights'][] = $row;
            }
        }

        foreach ($items('recommendations') as $item) {
            $row = [
                'recommendation' => $text($item['recommendation'] ?? null, 2000),
                'reason' => $text($item['reason'] ?? null, 2000) ?: null,
                'priority' => $oneOf($item['priority'] ?? null, ['high', 'medium', 'low'], 'medium'),
                'related_module' => $oneOf($item['related_module'] ?? null, $modules, 'general'),
            ];
            if ($row['recommendation'] !== '') {
                $clean['recommendations'][] = $row;
            }
        }

        foreach ($items('alerts') as $item) {
            $row = [
                'title' => $text($item['title'] ?? null, 255),
                'message' => $text($item['message'] ?? null, 2000),
                'severity' => $oneOf($item['severity'] ?? null, ['warning', 'critical'], 'warning'),
                'module' => $oneOf($item['module'] ?? null, $modules, 'general'),
            ];
            if ($row['title'] !== '' && $row['message'] !== '') {
                $clean['alerts'][] = $row;
            }
        }

        if (!$clean['insights'] && !$clean['recommendations'] && !$clean['alerts']) {
            throw new \RuntimeException('The AI answer had no usable items.');
        }

        return $clean;
    }

    private function save(int $companyId, array $metrics, array $scores, array $result): void
    {
        $yesterday = AiBusinessHealthScore::where('created_by', $companyId)
            ->whereDate('analysis_date', today()->subDay())
            ->first();
        $diff = $yesterday ? $scores['score'] - $yesterday->score : 0;

        $owned = ['analysis_date' => today(), 'created_by' => $companyId];

        $healthScore = AiBusinessHealthScore::create($scores + $owned + [
            'raw_metrics' => $metrics,
            'trend' => $diff > 1 ? 'improving' : ($diff < -1 ? 'declining' : 'stable'),
        ]);

        $owned['health_score_id'] = $healthScore->id;

        foreach ($result['insights'] as $row) {
            AiBusinessInsight::create($row + $owned);
        }
        foreach ($result['recommendations'] as $row) {
            AiBusinessRecommendation::create($row + $owned);
        }
        foreach ($result['alerts'] as $row) {
            AiBusinessAlert::create($row + $owned);
        }
    }
}
