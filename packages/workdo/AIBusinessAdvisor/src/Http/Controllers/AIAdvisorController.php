<?php

namespace Workdo\AIBusinessAdvisor\Http\Controllers;

use Workdo\AIBusinessAdvisor\Models\AiBusinessAlert;
use Workdo\AIBusinessAdvisor\Models\AiBusinessHealthScore;
use Workdo\AIBusinessAdvisor\Models\AiBusinessInsight;
use Workdo\AIBusinessAdvisor\Models\AiBusinessRecommendation;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\AIBusinessAdvisor\Services\AdvisorRunService;

class AIAdvisorController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-ai-business-advisor')){
            $userId = creatorId();
            $selectedDate = request()->query('date');
            if (validator(['date' => $selectedDate], ['date' => 'nullable|date_format:Y-m-d'])->fails()) {
                $selectedDate = null;
            }

            if ($selectedDate) {
                $selectedScore = AiBusinessHealthScore::where('created_by', $userId)
                    ->whereDate('analysis_date', $selectedDate)
                    ->first();

                $latestScore = $selectedScore;
                $hasSelectedDateData = (bool) $selectedScore;
            } else {
                $todayScore = AiBusinessHealthScore::where('created_by', $userId)
                    ->whereDate('analysis_date', today())
                    ->first();

                $latestScore = $todayScore ?? AiBusinessHealthScore::where('created_by', $userId)
                    ->orderByDesc('analysis_date')
                    ->first();

                $hasSelectedDateData = (bool) $todayScore;
            }

            $healthScoreId = $latestScore?->id;

            $insights = AiBusinessInsight::where('created_by', $userId)
                ->where('health_score_id', $healthScoreId)
                ->orderBy('is_dismissed')
                ->orderByRaw("FIELD(severity, 'critical', 'warning', 'info', 'positive')")
                ->get();

            $recommendations = AiBusinessRecommendation::where('created_by', $userId)
                ->where('health_score_id', $healthScoreId)
                ->orderByRaw("FIELD(status, 'pending', 'done', 'dismissed')")
                ->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")
                ->get();

            $alerts = AiBusinessAlert::where('created_by', $userId)
                ->when($selectedDate, fn($q) => $q->whereDate('analysis_date', $selectedDate))
                ->orderBy('is_resolved')
                ->orderByRaw("FIELD(severity, 'critical', 'warning')")
                ->get();

            $scoreHistory = AiBusinessHealthScore::where('created_by', $userId)
                ->orderByDesc('analysis_date')
                ->limit(7)
                ->get(['score', 'analysis_date', 'trend']);

            return Inertia::render('AIBusinessAdvisor/AIBusinessAdvisor/AIBusinessAdvisor', [
                'health_score'     => $latestScore?->makeHidden('raw_metrics'),
                'insights'         => $insights,
                'recommendations'  => $recommendations,
                'alerts'           => $alerts,
                'score_history'    => $scoreHistory,
                'analysis_date'    => $latestScore?->analysis_date,
                'has_today_data'   => $hasSelectedDateData,
                'aiAdvisorEnabled' => AdvisorRunService::enabled(),
                'today'            => today()->toDateString(),
                'selected_date'    => $selectedDate,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function markDone($id)
    {
        if (Auth::user()->can('manage-ai-business-adviser-status')) {
            AiBusinessRecommendation::where('id', $id)
                ->where('created_by', creatorId())
                ->update(['status' => 'done', 'actioned_at' => now()]);

            return back()->with('success', __('Recommendation marked as done.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function dismiss($id)
    {
        if (Auth::user()->can('manage-ai-business-adviser-status')) {
            AiBusinessRecommendation::where('id', $id)
                ->where('created_by', creatorId())
                ->update(['status' => 'dismissed', 'actioned_at' => now()]);

            return back()->with('success', __('Recommendation dismissed.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function dismissInsight($id)
    {
        if (Auth::user()->can('manage-ai-business-adviser-status')) {
            AiBusinessInsight::where('id', $id)
                ->where('created_by', creatorId())
                ->update(['is_dismissed' => true]);

            return back()->with('success', __('Insight dismissed.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function resolveAlert($id)
    {
        if (Auth::user()->can('manage-ai-business-adviser-status')) {
            AiBusinessAlert::where('id', $id)
                ->where('created_by', creatorId())
                ->update(['is_resolved' => true, 'resolved_at' => now()]);

            return back()->with('success', __('Alert resolved.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function generateNow(AdvisorRunService $advisor)
    {
        if (Auth::user()->can('manage-ai-business-advisor')) {
            if (!app()->runningInConsole()) {
                set_time_limit(180); // the AI answer can take up to two minutes
            }

            return match ($advisor->run(creatorId())) {
                AdvisorRunService::DONE => back()->with('success', __('Analysis completed successfully.')),
                AdvisorRunService::ALREADY_DONE => back()->with('warning', __("Today's analysis already done.")),
                AdvisorRunService::DISABLED => back()->with('error', __('AI Advisor is disabled by superadmin.')),
                AdvisorRunService::NO_ACCESS => back()->with('error', __('Permission denied')),
                AdvisorRunService::NOT_CONFIGURED => back()->with('error', __('AI Agent is not configured. Please configure it in Settings → AI Agent.')),
                AdvisorRunService::BUSY => back()->with('warning', __('An analysis is already running. Please wait.')),
                AdvisorRunService::TOO_MANY_ATTEMPTS => back()->with('error', __('The analysis failed several times today. Please check the AI Agent settings and try again tomorrow.')),
                default => back()->with('error', __('The analysis failed. Please check the AI Agent settings and try again.')),
            };
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
