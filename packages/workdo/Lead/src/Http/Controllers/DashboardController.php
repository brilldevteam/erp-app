<?php

namespace Workdo\Lead\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Inertia\Inertia;
use Workdo\Lead\Models\ClientDeal;
use Workdo\Lead\Models\Deal;
use Workdo\Lead\Models\DealCall;
use Workdo\Lead\Models\DealStage;
use Workdo\Lead\Models\DealTask;
use Workdo\Lead\Models\Lead;
use Workdo\Lead\Models\LeadCall;
use Workdo\Lead\Models\LeadItem;
use Workdo\Lead\Models\LeadTask;
use Workdo\Lead\Models\Pipeline;
use Workdo\Lead\Models\Source;
use Workdo\Lead\Models\UserDeal;
use Workdo\Lead\Models\UserLead;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if(Auth::user()->can('manage-crm-dashboard')){
            $user = Auth::user();
            
            if ($user->type == 'client') {
                return $this->clientDashboard($request);
            }
            
            if ($user->type != 'company') {
                return $this->userDashboard($request);
            }
            
            $deal = Deal::where('created_by', creatorId());
            $lead = Lead::where('created_by', creatorId());
            $totalLeads = $lead->count();
            $totalDeals = $deal->count();
            // Separate queries: chaining both filters onto one builder always counted 0 clients.
            // Users = the company's staff (vendors and clients are not users of the CRM).
            $totalUsers = User::where('created_by', creatorId())->emp([], ['hr'])->count();
            $totalClients = User::where('created_by', creatorId())->where('type', 'client')->count();
            $convertedLeads = (clone $lead)->where('is_converted', true)->count();
            $wonDeals = (clone $deal)->where('status', 'Won')->count();
            $totalDealValue = (float) (clone $deal)->sum('price');
            $pendingLeadTasks = LeadTask::where('created_by', creatorId())->where('status', '!=', 'Complete')->count();
            $pendingDealTasks = DealTask::where('created_by', creatorId())->where('status', '!=', 'Complete')->count();
            $completedTasks = LeadTask::where('created_by', creatorId())->where('status', 'Complete')->count()
                + DealTask::where('created_by', creatorId())->where('status', 'Complete')->count();

            $monthlyActivity = collect(range(5, 0))->map(function ($monthsAgo) {
                $month = Carbon::now()->subMonths($monthsAgo);

                return [
                    'month' => $month->format('M'),
                    'leads' => Lead::where('created_by', creatorId())->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count(),
                    'deals' => Deal::where('created_by', creatorId())->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count(),
                ];
            })->values();

            $taskPriority = collect(['High', 'Medium', 'Low'])->map(function ($priority) {
                return [
                    'name' => $priority,
                    'value' => LeadTask::where('created_by', creatorId())->where('priority', $priority)->count()
                        + DealTask::where('created_by', creatorId())->where('priority', $priority)->count(),
                ];
            });

            $normalizeSourceIds = static function ($value): array {
                if (is_array($value)) {
                    return array_map('strval', $value);
                }

                if ($value === null || $value === '') {
                    return [];
                }

                $decoded = json_decode((string) $value, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    return array_map('strval', is_array($decoded) ? $decoded : [$decoded]);
                }

                return array_values(array_filter(array_map(
                    static fn ($id) => trim($id, " \t\n\r\0\x0B[]\"'"),
                    explode(',', (string) $value)
                )));
            };
            $leadSourceIds = DB::table('leads')->where('created_by', creatorId())->pluck('sources')->map($normalizeSourceIds);
            $dealSourceIds = DB::table('deals')->where('created_by', creatorId())->pluck('sources')->map($normalizeSourceIds);

            $sourcePerformance = Source::where('created_by', creatorId())->get()->map(function ($source) use ($leadSourceIds, $dealSourceIds) {
                $sourceId = (string) $source->id;

                return [
                    'name' => $source->name,
                    'leads' => $leadSourceIds->filter(fn ($ids) => in_array($sourceId, $ids, true))->count(),
                    'deals' => $dealSourceIds->filter(fn ($ids) => in_array($sourceId, $ids, true))->count(),
                ];
            })->sortByDesc(fn ($source) => $source['leads'] + $source['deals'])->take(5)->values();

            $pipelineOverview = Pipeline::where('created_by', creatorId())->get()->map(function ($pipeline) {
                $pipelineDeals = Deal::where('created_by', creatorId())->where('pipeline_id', $pipeline->id);

                return [
                    'id' => $pipeline->id,
                    'name' => $pipeline->name,
                    'leads' => Lead::where('created_by', creatorId())->where('pipeline_id', $pipeline->id)->count(),
                    'deals' => (clone $pipelineDeals)->count(),
                    'value' => (float) (clone $pipelineDeals)->sum('price'),
                ];
            })->sortByDesc('value')->values();

            $recentTasks = LeadTask::where('created_by', creatorId())->with('lead:id,name')->latest('date')->take(5)->get()->map(fn ($task) => [
                'id' => 'lead-' . $task->id,
                'name' => $task->name,
                'record' => $task->lead?->name,
                'type' => 'Lead',
                'priority' => $task->priority,
                'status' => $task->status,
                'date' => $task->date?->format('Y-m-d'),
            ])->concat(DealTask::where('created_by', creatorId())->with('deal:id,name')->latest('date')->take(5)->get()->map(fn ($task) => [
                'id' => 'deal-' . $task->id,
                'name' => $task->name,
                'record' => $task->deal?->name,
                'type' => 'Deal',
                'priority' => $task->priority,
                'status' => $task->status,
                'date' => $task->date?->format('Y-m-d'),
            ]))->sortByDesc('date')->take(6)->values();

            // Recent deals
            $recentDeals = (clone $deal)
                ->with('stage')
                ->orderBy('created_at', 'desc')
                ->take(5)
                ->get();

            // Recent leads
            $recentLeads = (clone $lead)
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(['id', 'name', 'subject', 'created_at']);

            // Calendar events from deal tasks and lead tasks
            $calendarEvents = [];
            
            if ($user->type == 'company') {
                // Deal tasks
                $deals = (clone $deal)->with('tasks')->get();
                foreach ($deals as $dealItem) {
                    foreach ($dealItem->tasks as $task) {
                        $calendarEvents[] = [
                            'id' => 'deal_' . $task->id,
                            'title' => $task->name,
                            'startDate' => $task->date->format('Y-m-d'),
                            'endDate' => $task->date->format('Y-m-d'),
                            'time' => $task->time ? $task->time->format('H:i') : '09:00',
                            'status' => $task->status ? 'completed' : 'pending',
                            'name' => $dealItem->name,
                            'color' => $task->status ? '#10b981' : '#f59e0b',
                            'type' => 'Deal Task'
                        ];
                    }
                }
                
                // Lead tasks
                $leads = (clone $lead)->with('tasks')->get();
                foreach ($leads as $leadItem) {
                    foreach ($leadItem->tasks as $task) {
                        $calendarEvents[] = [
                            'id' => 'lead_' . $task->id,
                            'title' => $task->name,
                            'startDate' => $task->date->format('Y-m-d'),
                            'endDate' => $task->date->format('Y-m-d'),
                            'time' => $task->time ? $task->time->format('H:i') : '09:00',
                            'status' => $task->status ? 'completed' : 'pending',
                            'name' => $leadItem->name,
                            'color' => $task->status ? '#10b981' : '#3b82f6',
                            'type' => 'Lead Task'
                        ];
                    }
                }
            } elseif ($user->type == 'client') {
                $clientDeals = ClientDeal::where('client_id', $user->id)->with('deal.tasks')->get();
                foreach ($clientDeals as $clientDeal) {
                    foreach ($clientDeal->deal->tasks as $task) {
                        $calendarEvents[] = [
                            'id' => 'deal_' . $task->id,
                            'title' => $task->name,
                            'startDate' => $task->date->format('Y-m-d'),
                            'endDate' => $task->date->format('Y-m-d'),
                            'time' => $task->time ? $task->time->format('H:i') : '09:00',
                            'status' => $task->status ? 'completed' : 'pending',
                            'name' => $clientDeal->deal->name,
                            'color' => $task->status ? '#10b981' : '#f59e0b',
                            'type' => 'Deal Task'
                        ];
                    }
                }
            } else {
                // User deal tasks
                $userDeals = UserDeal::where('user_id', $user->id)->with('deal.tasks')->get();
                foreach ($userDeals as $userDeal) {
                    foreach ($userDeal->deal->tasks as $task) {
                        $calendarEvents[] = [
                            'id' => 'deal_' . $task->id,
                            'title' => $task->name,
                            'startDate' => $task->date->format('Y-m-d'),
                            'endDate' => $task->date->format('Y-m-d'),
                            'time' => $task->time ? $task->time->format('H:i') : '09:00',
                            'status' => $task->status ? 'completed' : 'pending',
                            'name' => $userDeal->deal->name,
                            'color' => $task->status ? '#10b981' : '#f59e0b',
                            'type' => 'Deal Task'
                        ];
                    }
                }
                
                // User lead tasks
                $userLeads = UserLead::where('user_id', $user->id)->with('lead.tasks')->get();
                foreach ($userLeads as $userLead) {
                    foreach ($userLead->lead->tasks as $task) {
                        $calendarEvents[] = [
                            'id' => 'lead_' . $task->id,
                            'title' => $task->name,
                            'startDate' => $task->date->format('Y-m-d'),
                            'endDate' => $task->date->format('Y-m-d'),
                            'time' => $task->time ? $task->time->format('H:i') : '09:00',
                            'status' => $task->status ? 'completed' : 'pending',
                            'name' => $userLead->lead->name,
                            'color' => $task->status ? '#10b981' : '#3b82f6',
                            'type' => 'Lead Task'
                        ];
                    }
                }
            }

            // Deal and Lead calls pie chart data
            $dealCallsChart = [];

            $dealIds = Deal::where('created_by', creatorId())->pluck('id');
            $leadIds = Lead::where('created_by', creatorId())->pluck('id');

            $totalDealCalls = DealCall::whereIn('deal_id', $dealIds)->count();
            $totalLeadCalls = LeadCall::whereIn('lead_id', $leadIds)->count();

            if ($totalDealCalls > 0) {
                $dealCallsChart[] = [
                    'name' => 'Deal Calls',
                    'value' => $totalDealCalls
                ];
            }

            if ($totalLeadCalls > 0) {
                $dealCallsChart[] = [
                    'name' => 'Lead Calls',
                    'value' => $totalLeadCalls
                ];
            }

            // Deals by stage chart data
            $pipelines = Pipeline::where('created_by', creatorId())->get(['id', 'name']);
            $pipelineId = $request->get('pipeline_id') ?: $pipelines->first()?->id;
            $dealStageChart = [];
            $dealStages = DealStage::where('created_by', creatorId())
                ->when($pipelineId, fn($q) => $q->where('pipeline_id', $pipelineId))
                ->orderBy('order', 'ASC')
                ->get();
            
            foreach ($dealStages as $stage) {
                $dealCount = (clone $deal)
                    ->where('stage_id', $stage->id)
                    ->count();
                
                $dealStageChart[] = [
                    'name' => $stage->name,
                    'deals' => $dealCount
                ];
            }

            $pipelines = Pipeline::where('created_by', creatorId())->get(['id', 'name']);

            return Inertia::render('Lead/Dashboard/CompanyDashboard', [
                'stats' => [
                    'total_leads' => $totalLeads,
                    'total_deals' => $totalDeals,
                    'total_users' => $totalUsers,
                    'total_clients' => $totalClients,
                    'converted_leads' => $convertedLeads,
                    'won_deals' => $wonDeals,
                    'total_deal_value' => $totalDealValue,
                    'pending_lead_tasks' => $pendingLeadTasks,
                    'pending_deal_tasks' => $pendingDealTasks,
                    'completed_tasks' => $completedTasks,
                ],
                'recentDeals' => $recentDeals,
                'recentLeads' => $recentLeads,
                'calendarEvents' => $calendarEvents,
                'dealCallsChart' => $dealCallsChart,
                'dealStageChart' => $dealStageChart,
                'pipelines' => $pipelines,
                'monthlyActivity' => $monthlyActivity,
                'taskPriority' => $taskPriority,
                'sourcePerformance' => $sourcePerformance,
                'pipelineOverview' => $pipelineOverview,
                'recentTasks' => $recentTasks,
                'message' => __('Lead Dashboard - Manage your leads and deals efficiently.')
            ]);
        }
        return back()->with('error', __('Permission denied'));
    }
    
    private function clientDashboard(Request $request)
    {
        $user = Auth::user();
        
        // Get assigned deals for client
        $assignedDealIds = ClientDeal::where('client_id', $user->id)->pluck('deal_id');
        $deals = Deal::whereIn('id', $assignedDealIds);
        
        // Get all stats from deals
        $totalDeals = (clone $deals)->count();
        $activeDealCount = (clone $deals)->where('status', 'Active')->count();
        $wonDealCount = (clone $deals)->where('status', 'Won')->count();
        $lossDealCount = (clone $deals)->where('status', 'Loss')->count();
        $totalDealValue = (float) (clone $deals)->sum('price');
        $completedTasks = DealTask::whereIn('deal_id', $assignedDealIds)->where('status', 'Complete')->count();
        $pendingTasks = DealTask::whereIn('deal_id', $assignedDealIds)->where('status', '!=', 'Complete')->count();
        
        // Recent deals assigned to client
        $recentDeals = (clone $deals)->with('stage')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();
            
        // Deal status chart
        $dealStatusChart = [
            ['name' => 'Active', 'value' => $activeDealCount],
            ['name' => 'Won', 'value' => $wonDealCount],
            ['name' => 'Loss', 'value' => $lossDealCount]
        ];
            
        // Calendar events from assigned deal tasks and lead tasks
        $calendarEvents = [];
        $clientDeals = ClientDeal::where('client_id', $user->id)->with('deal.tasks')->get();
        foreach ($clientDeals as $clientDeal) {
            foreach ($clientDeal->deal->tasks as $task) {
                $calendarEvents[] = [
                    'id' => 'deal_' . $task->id,
                    'title' => $task->name,
                    'startDate' => $task->date->format('Y-m-d'),
                    'endDate' => $task->date->format('Y-m-d'),
                    'time' => $task->time ? $task->time->format('H:i') : '09:00',
                    'status' => $task->status === 'Complete' ? 'completed' : 'pending',
                    'name' => $clientDeal->deal->name,
                    'color' => $task->status === 'Complete' ? '#10b981' : '#f59e0b',
                    'type' => 'Deal Task'
                ];
            }
        }
        
        $recentTasks = DealTask::whereIn('deal_id', $assignedDealIds)->with('deal:id,name')->latest('date')->take(6)->get()->map(fn ($task) => [
            'id' => $task->id,
            'name' => $task->name,
            'deal' => $task->deal?->name,
            'priority' => $task->priority,
            'status' => $task->status,
            'date' => $task->date?->format('Y-m-d'),
        ]);
        $dealStageChart = DealStage::whereIn('id', (clone $deals)->pluck('stage_id'))->get()->map(fn ($stage) => [
            'name' => $stage->name,
            'value' => Deal::whereIn('id', $assignedDealIds)->where('stage_id', $stage->id)->count(),
        ])->values();
        $monthlyActivity = collect(range(5, 0))->map(function ($monthsAgo) use ($assignedDealIds) {
            $month = Carbon::now()->subMonths($monthsAgo);
            return ['month' => $month->format('M'), 'deals' => Deal::whereIn('id', $assignedDealIds)->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count()];
        })->values();

        return Inertia::render('Lead/Dashboard/ClientDashboard', [
            'stats' => [
                'total_deals' => $totalDeals,
                'active_deals' => $activeDealCount,
                'won_deals' => $wonDealCount,
                'total_value' => $totalDealValue,
                'loss_deals' => $lossDealCount,
                'completed_tasks' => $completedTasks,
                'pending_tasks' => $pendingTasks,
            ],
            'recentDeals' => $recentDeals,
            'calendarEvents' => $calendarEvents,
            'dealStatusChart' => $dealStatusChart,
            'dealStageChart' => $dealStageChart,
            'monthlyActivity' => $monthlyActivity,
            'recentTasks' => $recentTasks,
            'message' => __('Client Dashboard - View your assigned deals.')
        ]);
    }
    
    private function userDashboard(Request $request)
    {
        $user = Auth::user();
        
        // Get assigned deals and leads for user
        $assignedDealIds = UserDeal::where('user_id', $user->id)->pluck('deal_id');
        $assignedLeadIds = UserLead::where('user_id', $user->id)->pluck('lead_id');
        
        $dealQuery = Deal::whereIn('id', $assignedDealIds);
        $leadQuery = Lead::whereIn('id', $assignedLeadIds);
        $assignedDeals = (clone $dealQuery)->count();
        $assignedLeads = (clone $leadQuery)->count();
        
        // Task statistics
        $completedTasks = DealTask::whereIn('deal_id', $assignedDealIds)
            ->where('status', 'Complete')->count() +
            LeadTask::whereIn('lead_id', $assignedLeadIds)
            ->where('status', 'Complete')->count();
            
        $pendingTasks = DealTask::whereIn('deal_id', $assignedDealIds)
            ->where('status', '!=', 'Complete')->count() +
            LeadTask::whereIn('lead_id', $assignedLeadIds)
            ->where('status', '!=', 'Complete')->count();
        
        // Recent assigned deals
        $recentDeals = Deal::whereIn('id', $assignedDealIds)
            ->with('stage')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();
            
        // Recent assigned leads
        $recentLeads = Lead::whereIn('id', $assignedLeadIds)
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get(['id', 'name', 'subject', 'created_at']);
        
        // Calendar events from assigned tasks
        $calendarEvents = [];
        
        // Deal tasks
        $userDeals = UserDeal::where('user_id', $user->id)->with('deal.tasks')->get();
        foreach ($userDeals as $userDeal) {
            foreach ($userDeal->deal->tasks as $task) {
                $calendarEvents[] = [
                    'id' => 'deal_' . $task->id,
                    'title' => $task->name,
                    'startDate' => $task->date->format('Y-m-d'),
                    'endDate' => $task->date->format('Y-m-d'),
                    'time' => $task->time ? $task->time->format('H:i') : '09:00',
                    'status' => $task->status === 'Complete' ? 'completed' : 'pending',
                    'name' => $userDeal->deal->name,
                    'color' => $task->status === 'Complete' ? '#10b981' : '#f59e0b',
                    'type' => 'Deal Task'
                ];
            }
        }
        
        // Lead tasks
        $userLeads = UserLead::where('user_id', $user->id)->with('lead.tasks')->get();
        foreach ($userLeads as $userLead) {
            foreach ($userLead->lead->tasks as $task) {
                $calendarEvents[] = [
                    'id' => 'lead_' . $task->id,
                    'title' => $task->name,
                    'startDate' => $task->date->format('Y-m-d'),
                    'endDate' => $task->date->format('Y-m-d'),
                    'time' => $task->time ? $task->time->format('H:i') : '09:00',
                    'status' => $task->status === 'Complete' ? 'completed' : 'pending',
                    'name' => $userLead->lead->name,
                    'color' => $task->status === 'Complete' ? '#10b981' : '#3b82f6',
                    'type' => 'Lead Task'
                ];
            }
        }
        
        // Total amount from assigned deals
        $totalAmount = (float) (clone $dealQuery)->sum('price');
        $wonDeals = (clone $dealQuery)->where('status', 'Won')->count();
        $convertedLeads = (clone $leadQuery)->where('is_converted', true)->count();
        $taskPriority = collect(['High', 'Medium', 'Low'])->map(fn ($priority) => [
            'name' => $priority,
            'value' => DealTask::whereIn('deal_id', $assignedDealIds)->where('priority', $priority)->count()
                + LeadTask::whereIn('lead_id', $assignedLeadIds)->where('priority', $priority)->count(),
        ]);
        $recentTasks = DealTask::whereIn('deal_id', $assignedDealIds)->with('deal:id,name')->latest('date')->take(5)->get()->map(fn ($task) => [
            'id' => 'deal-' . $task->id, 'name' => $task->name, 'record' => $task->deal?->name, 'type' => 'Deal', 'priority' => $task->priority, 'status' => $task->status, 'date' => $task->date?->format('Y-m-d'),
        ])->concat(LeadTask::whereIn('lead_id', $assignedLeadIds)->with('lead:id,name')->latest('date')->take(5)->get()->map(fn ($task) => [
            'id' => 'lead-' . $task->id, 'name' => $task->name, 'record' => $task->lead?->name, 'type' => 'Lead', 'priority' => $task->priority, 'status' => $task->status, 'date' => $task->date?->format('Y-m-d'),
        ]))->sortByDesc('date')->take(6)->values();
        $monthlyActivity = collect(range(5, 0))->map(function ($monthsAgo) use ($assignedDealIds, $assignedLeadIds) {
            $month = Carbon::now()->subMonths($monthsAgo);
            return [
                'month' => $month->format('M'),
                'leads' => Lead::whereIn('id', $assignedLeadIds)->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count(),
                'deals' => Deal::whereIn('id', $assignedDealIds)->whereYear('created_at', $month->year)->whereMonth('created_at', $month->month)->count(),
            ];
        })->values();
        
        // Task status chart
        $taskStatusChart = [
            ['name' => 'Completed', 'value' => $completedTasks],
            ['name' => 'Pending', 'value' => $pendingTasks]
        ];
        
        return Inertia::render('Lead/Dashboard/UserDashboard', [
            'stats' => [
                'assigned_deals' => $assignedDeals,
                'assigned_leads' => $assignedLeads,
                'completed_tasks' => $completedTasks,
                'pending_tasks' => $pendingTasks,
                'total_amount' => $totalAmount,
                'won_deals' => $wonDeals,
                'converted_leads' => $convertedLeads,
            ],
            'recentDeals' => $recentDeals,
            'recentLeads' => $recentLeads,
            'calendarEvents' => $calendarEvents,
            'taskStatusChart' => $taskStatusChart,
            'taskPriority' => $taskPriority,
            'recentTasks' => $recentTasks,
            'monthlyActivity' => $monthlyActivity,
            'message' => __('User Dashboard - View your assigned leads and deals.')
        ]);
    }
}
