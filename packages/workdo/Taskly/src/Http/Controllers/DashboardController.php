<?php

namespace Workdo\Taskly\Http\Controllers;

use App\Models\User;
use App\Models\Warehouse;
use App\Models\Order;
use App\Models\Plan;
use App\Models\DemoItem;
use App\Models\DemoType;
use App\Models\HelpdeskTicket;
use App\Models\Transfer;
use App\Models\LoginHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Routing\Controller;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectBug;
use Workdo\Taskly\Models\ProjectTask;
use Workdo\Taskly\Models\ProjectPayment;
use Workdo\Taskly\Models\TaskStage;
use Workdo\Taskly\Models\BugStage;

class DashboardController extends Controller
{
    public function index()
    {
        if (
            Auth::user()->can('manage-project-dashboard')
            || (
                Auth::user()->hasRole('production-client')
                && Auth::user()->can('view-video-production')
            )
        )
        {
            $user = Auth::user();
            $userType = $user->type;

            // Route to appropriate dashboard based on user type
            switch ($userType) {
                case 'company':
                    return $this->companyDashboard();
                case 'client':
                    return $this->clientDashboard();
                case 'staff':
                default:
                    return $this->staffDashboard();
            }
        }
    }

    private function companyDashboard()
    {
        $user = Auth::user();
        $creatorId = creatorId();

        // 1. Get completed stage IDs for tasks & resolved stage IDs for bugs
        $completedStageIds = TaskStage::where(function($q) use ($creatorId) {
            $q->where('created_by', $creatorId)->orWhereNull('created_by');
        })->where('complete', true)->pluck('id')->toArray();

        $resolvedBugStageIds = BugStage::where(function($q) use ($creatorId) {
            $q->where('created_by', $creatorId)->orWhereNull('created_by');
        })->where('complete', true)->pluck('id')->toArray();

        // 2. Company-wide Stats
        $now = Carbon::today()->toDateString();
        $projectStats = Project::where('created_by', $creatorId)
            ->selectRaw("
                COUNT(*) as total_projects,
                SUM(CASE WHEN end_date < '{$now}' AND status != 'Finished' THEN 1 ELSE 0 END) as overdue_projects
            ")->first();
        $totalProjects = (int) ($projectStats->total_projects ?? 0);
        $overdueProjects = (int) ($projectStats->overdue_projects ?? 0);

        $taskStats = ProjectTask::where('created_by', $creatorId)
            ->selectRaw("
                COUNT(*) as total_tasks,
                SUM(CASE WHEN stage_id IN (" . (!empty($completedStageIds) ? implode(',', $completedStageIds) : '0') . ") THEN 1 ELSE 0 END) as completed_tasks
            ")->first();
        $totalTasks = (int) ($taskStats->total_tasks ?? 0);
        $completedTasks = (int) ($taskStats->completed_tasks ?? 0);

        $bugStatsRaw = ProjectBug::where('created_by', $creatorId)
            ->selectRaw("
                COUNT(*) as total_bugs,
                SUM(CASE WHEN stage_id IN (" . (!empty($resolvedBugStageIds) ? implode(',', $resolvedBugStageIds) : '0') . ") THEN 1 ELSE 0 END) as resolved_bugs
            ")->first();
        $totalBugs = (int) ($bugStatsRaw->total_bugs ?? 0);
        $resolvedBugs = (int) ($bugStatsRaw->resolved_bugs ?? 0);
        $bugStats = [
            'open' => max(0, $totalBugs - $resolvedBugs),
            'resolved' => $resolvedBugs,
        ];

        $userCounts = User::where('created_by', $creatorId)
            ->whereIn('type', ['staff', 'client'])
            ->selectRaw("
                SUM(CASE WHEN type = 'staff' THEN 1 ELSE 0 END) as total_users,
                SUM(CASE WHEN type = 'client' THEN 1 ELSE 0 END) as total_clients
            ")->first();
        $totalUsers = (int) ($userCounts->total_users ?? 0);
        $totalClients = (int) ($userCounts->total_clients ?? 0);

        // 3. Company Recent Tasks (Eager loaded + Batch assignees to fix N+1)
        $recentTasksRaw = ProjectTask::with([
            'project' => fn($q) => $q->select('id', 'name'),
            'taskStage' => fn($q) => $q->select('id', 'name', 'color', 'complete'),
        ])
            ->where('created_by', $creatorId)
            ->latest()
            ->limit(8)
            ->get();

        $allAssigneeIds = [];
        foreach ($recentTasksRaw as $task) {
            if ($task->assigned_to) {
                $ids = $this->assigneeIds($task->assigned_to);
                if (is_array($ids)) {
                    foreach ($ids as $id) {
                        if (is_numeric($id) && (int) $id > 0) {
                            $allAssigneeIds[] = (int) $id;
                        }
                    }
                }
            }
        }

        $assigneesMap = !empty($allAssigneeIds)
            ? User::whereIn('id', array_unique($allAssigneeIds))
                ->select('id', 'name', 'avatar')
                ->get()
                ->keyBy('id')
            : collect();

        $recentTasks = $recentTasksRaw->map(function($task) use ($assigneesMap) {
            $assigneeNames = [];
            $assigneeList = [];
            if ($task->assigned_to) {
                $ids = $this->assigneeIds($task->assigned_to);
                if (is_array($ids)) {
                    foreach ($ids as $id) {
                        $u = $assigneesMap->get((int) $id);
                        if ($u) {
                            $assigneeNames[] = $u->name;
                            $assigneeList[] = ['name' => $u->name, 'avatar' => $u->avatar];
                        }
                    }
                }
            }

            return [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority ?? 'Medium',
                'project' => $task->project->name ?? 'No Project',
                'stage' => $task->taskStage->name ?? 'No Stage',
                'stage_color' => $task->taskStage->color ?? null,
                'assignee' => !empty($assigneeNames) ? implode(', ', $assigneeNames) : 'Unassigned',
                'assignees' => $assigneeList,
                'created_at' => $task->created_at ? $task->created_at->format('M d, Y') : '',
                'is_completed' => $task->taskStage ? (bool) $task->taskStage->complete : false,
            ];
        });

        // 4. Company Project Status Distribution (Single Group By Query)
        $projectStatusCounts = Project::where('created_by', $creatorId)
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $projectStatus = [
            ['name' => 'Ongoing', 'value' => (int) ($projectStatusCounts['Ongoing'] ?? 0), 'color' => '#3b82f6'],
            ['name' => 'Finished', 'value' => (int) ($projectStatusCounts['Finished'] ?? 0), 'color' => '#10b981'],
            ['name' => 'On Hold', 'value' => (int) (($projectStatusCounts['Onhold'] ?? 0) + ($projectStatusCounts['On Hold'] ?? 0)), 'color' => '#f59e0b'],
        ];

        // 5. Company Task Priority Distribution (Single Group By Query)
        $taskPriorityCounts = ProjectTask::where('created_by', $creatorId)
            ->selectRaw('priority, count(*) as count')
            ->groupBy('priority')
            ->pluck('count', 'priority');

        $taskPriority = [
            ['name' => 'High', 'value' => (int) ($taskPriorityCounts['High'] ?? 0), 'color' => '#ef4444'],
            ['name' => 'Medium', 'value' => (int) ($taskPriorityCounts['Medium'] ?? 0), 'color' => '#f59e0b'],
            ['name' => 'Low', 'value' => (int) ($taskPriorityCounts['Low'] ?? 0), 'color' => '#10b981'],
        ];

        // 6. Company Team Performance (Single Task Fetch + PHP In-Memory Count)
        $tasksForTeam = ProjectTask::where('created_by', $creatorId)
            ->whereNotNull('assigned_to')
            ->where('assigned_to', '!=', '')
            ->select('id', 'assigned_to', 'stage_id')
            ->get();

        $userTaskCounts = [];
        foreach ($tasksForTeam as $task) {
            $ids = $this->assigneeIds($task->assigned_to);

            if (is_array($ids)) {
                $isCompleted = !empty($completedStageIds) && in_array($task->stage_id, $completedStageIds);
                foreach ($ids as $userId) {
                    $userId = (int) $userId;
                    if ($userId > 0) {
                        if (!isset($userTaskCounts[$userId])) {
                            $userTaskCounts[$userId] = ['total' => 0, 'completed' => 0];
                        }
                        $userTaskCounts[$userId]['total']++;
                        if ($isCompleted) {
                            $userTaskCounts[$userId]['completed']++;
                        }
                    }
                }
            }
        }

        $teamPerformance = collect();
        if (!empty($userTaskCounts)) {
            uasort($userTaskCounts, fn($a, $b) => $b['total'] <=> $a['total']);
            $userIdsToFetch = array_slice(array_keys($userTaskCounts), 0, 15);
            $users = User::whereIn('id', $userIdsToFetch)
                ->select('id', 'name', 'avatar')
                ->get()
                ->keyBy('id');

            foreach ($userTaskCounts as $uId => $counts) {
                $userObj = $users->get($uId);
                if ($userObj) {
                    $total = $counts['total'];
                    $comp = $counts['completed'];
                    $teamPerformance->push([
                        'name' => $userObj->name,
                        'avatar' => $userObj->avatar,
                        'total_tasks' => $total,
                        'completed_tasks' => $comp,
                        'completion_rate' => $total > 0 ? (int) round(($comp / $total) * 100) : 0,
                    ]);
                    if ($teamPerformance->count() >= 6) {
                        break;
                    }
                }
            }
        }

        // 7. Company Monthly Progress (last 6 months - 2 range queries instead of 12 queries)
        $sixMonthsAgo = $this->month(5);
        $driver = DB::connection()->getDriverName();
        $dateExprCreated = $driver === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";

        $createdCounts = ProjectTask::where('created_by', $creatorId)
            ->where('created_at', '>=', $sixMonthsAgo)
            ->selectRaw("{$dateExprCreated} as ym, COUNT(*) as count")
            ->groupBy('ym')
            ->pluck('count', 'ym');

        // Group by creation month: editing a completed task must not move its chart count.
        $completedQuery = ProjectTask::where('created_by', $creatorId)
            ->where('created_at', '>=', $sixMonthsAgo);

        if (!empty($completedStageIds)) {
            $completedQuery->whereIn('stage_id', $completedStageIds);
        } else {
            $completedQuery->whereRaw('1 = 0');
        }

        $completedCounts = $completedQuery
            ->selectRaw("{$dateExprCreated} as ym, COUNT(*) as count")
            ->groupBy('ym')
            ->pluck('count', 'ym');

        $monthlyProgress = [];
        for ($i = 5; $i >= 0; $i--) {
            $date = $this->month($i);
            $ym = $date->format('Y-m');
            $monthlyProgress[] = [
                'month' => $date->format('M'),
                'created' => (int) ($createdCounts[$ym] ?? 0),
                'completed' => (int) ($completedCounts[$ym] ?? 0),
            ];
        }

        // 8. Payment Statistics (Single Aggregate Query instead of 5 separate queries)
        $paymentStatsRaw = ProjectPayment::where('created_by', $creatorId)
            ->selectRaw("
                COUNT(*) as total_payments,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft_payments,
                SUM(CASE WHEN status = 'posted' THEN 1 ELSE 0 END) as posted_payments,
                COALESCE(SUM(total_amount), 0) as total_amount,
                COALESCE(SUM(balance_amount), 0) as balance_amount
            ")->first();

        $totalPaymentAmount = (float) ($paymentStatsRaw->total_amount ?? 0);
        $totalBalanceAmount = (float) ($paymentStatsRaw->balance_amount ?? 0);

        $paymentStats = [
            'total_payments' => (int) ($paymentStatsRaw->total_payments ?? 0),
            'draft_payments' => (int) ($paymentStatsRaw->draft_payments ?? 0),
            'posted_payments' => (int) ($paymentStatsRaw->posted_payments ?? 0),
            'total_amount' => $totalPaymentAmount,
            'paid_amount' => $totalPaymentAmount - $totalBalanceAmount,
            'balance_amount' => $totalBalanceAmount,
        ];

        // 9. Recent Payments (Eager loaded with selected columns)
        $recentPayments = ProjectPayment::with([
            'project' => fn($q) => $q->select('id', 'name'),
            'customer' => fn($q) => $q->select('id', 'name'),
        ])
            ->where('created_by', $creatorId)
            ->latest()
            ->limit(5)
            ->get()
            ->map(function($payment) {
                return [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'project' => $payment->project->name ?? 'N/A',
                    'customer' => $payment->customer->name ?? 'N/A',
                    'total_amount' => $payment->total_amount,
                    'balance_amount' => $payment->balance_amount,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date,
                ];
            });

        return Inertia::render('Taskly/Dashboard/CompanyDashboard', [
            'stats' => [
                'total_projects' => $totalProjects,
                'total_tasks' => $totalTasks,
                'total_bugs' => $totalBugs,
                'total_users' => $totalUsers,
                'total_clients' => $totalClients,
                'completed_tasks' => $completedTasks,
                'completion_rate' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0,
                'overdue_projects' => $overdueProjects,
            ],
            'recentTasks' => $recentTasks,
            'projectStatus' => $projectStatus,
            'taskPriority' => $taskPriority,
            'teamPerformance' => $teamPerformance,
            'monthlyProgress' => $monthlyProgress,
            'bugStats' => $bugStats,
            'paymentStats' => $paymentStats,
            'recentPayments' => $recentPayments,
        ]);
    }

    private function clientDashboard()
    {
        $user = Auth::user();
        $creatorId = creatorId();

        // Client-specific projects
        $clientProjects = Project::where('created_by', $creatorId)
            ->whereHas('clients', function($query) use ($user) {
                $query->where('client_id', $user->id);
            })
            ->with(['clients', 'tasks' => fn ($query) => $query->where('created_by', $creatorId)->with('taskStage')])
            ->get();

        // Client-specific tasks (from client's projects)
        $clientProjectIds = $clientProjects->pluck('id');
        $clientTasks = ProjectTask::where('created_by', $creatorId)
            ->whereIn('project_id', $clientProjectIds)
            ->with(['project', 'taskStage'])
            ->latest()
            ->get();

        $completedTasks = $clientTasks->filter(function($task) {
            return $task->taskStage && $task->taskStage->complete;
        })->count();

        // Recent tasks for client (from client's projects)
        $recentClientTasksRaw = $clientTasks->take(6);
        $allAssigneeIds = [];
        foreach ($recentClientTasksRaw as $task) {
            if ($task->assigned_to) {
                $ids = $this->assigneeIds($task->assigned_to);
                if (is_array($ids)) {
                    foreach ($ids as $id) {
                        if (is_numeric($id) && (int) $id > 0) {
                            $allAssigneeIds[] = (int) $id;
                        }
                    }
                }
            }
        }
        $assigneesMap = !empty($allAssigneeIds)
            ? User::whereIn('id', array_unique($allAssigneeIds))->pluck('name', 'id')
            : collect();

        $recentTasks = $recentClientTasksRaw->map(function($task) use ($assigneesMap) {
            $assigneeNames = [];
            if ($task->assigned_to) {
                $ids = $this->assigneeIds($task->assigned_to);
                if (is_array($ids)) {
                    foreach ($ids as $id) {
                        if ($name = $assigneesMap->get((int) $id)) {
                            $assigneeNames[] = $name;
                        }
                    }
                }
            }

            return [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority ?? 'Medium',
                'project' => $task->project->name ?? 'No Project',
                'stage' => $task->taskStage->name ?? 'No Stage',
                'stage_color' => $task->taskStage->color ?? null,
                'assignee' => !empty($assigneeNames) ? implode(', ', $assigneeNames) : 'Unassigned',
                'created_at' => $task->created_at ? $task->created_at->format('M d, Y') : '',
                'is_completed' => $task->taskStage ? (bool) $task->taskStage->complete : false
            ];
        });

        // Project progress for client
        $projectProgress = $clientProjects->map(function($project) {
            $totalTasks = $project->tasks->count();
            $completedTasks = $project->tasks->filter(function($task) {
                return $task->taskStage && $task->taskStage->complete;
            })->count();

            return [
                'name' => $project->name,
                'progress' => $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0,
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedTasks,
                'status' => $project->status
            ];
        });

        // Client Payment Statistics
        $clientPayments = ProjectPayment::where('created_by', $creatorId)
            ->where('customer_id', $user->id)
            ->get();

        $totalClientPayments = $clientPayments->count();
        $totalClientAmount = $clientPayments->sum('total_amount');
        $totalClientBalance = $clientPayments->sum('balance_amount');
        $paidClientAmount = $totalClientAmount - $totalClientBalance;

        $clientPaymentStats = [
            'total_payments' => $totalClientPayments,
            'total_amount' => $totalClientAmount,
            'paid_amount' => $paidClientAmount,
            'balance_amount' => $totalClientBalance
        ];

        // Recent Client Payments
        $recentClientPayments = ProjectPayment::with(['project'])
            ->where('created_by', $creatorId)
            ->where('customer_id', $user->id)
            ->where('status', 'posted')
            ->latest()
            ->limit(5)
            ->get()
            ->map(function($payment) {
                return [
                    'id' => $payment->id,
                    'payment_number' => $payment->payment_number,
                    'project' => $payment->project->name ?? 'N/A',
                    'total_amount' => $payment->total_amount,
                    'balance_amount' => $payment->balance_amount,
                    'status' => $payment->status,
                    'payment_date' => $payment->payment_date
                ];
            });

        return Inertia::render('Taskly/Dashboard/ClientDashboard', [
            'stats' => [
                'total_projects' => $clientProjects->count(),
                'total_tasks' => $clientTasks->count(),
                'completed_tasks' => $completedTasks,
                'completion_rate' => $clientTasks->count() > 0 ? round(($completedTasks / $clientTasks->count()) * 100) : 0,
                'pending_tasks' => $clientTasks->count() - $completedTasks
            ],
            'recentTasks' => $recentTasks,
            'projectProgress' => $projectProgress,
            'clientProjects' => $clientProjects->map(function($project) {
                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'status' => $project->status,
                    'start_date' => $project->start_date,
                    'end_date' => $project->end_date
                ];
            }),
            'paymentStats' => $clientPaymentStats,
            'recentPayments' => $recentClientPayments
        ]);
    }

    private function staffDashboard()
    {
        $user = Auth::user();
        $creatorId = creatorId();

        // Normalize assignments before loading task details and related records.
        $personalTaskIds = ProjectTask::where('created_by', $creatorId)
            ->whereNotNull('assigned_to')
            ->get(['id', 'assigned_to'])
            ->filter(fn ($task) => in_array((int) $user->id, $this->assigneeIds($task->assigned_to), true))
            ->pluck('id');

        $personalTasks = ProjectTask::where('created_by', $creatorId)
            ->whereIn('id', $personalTaskIds)
            ->with(['project:id,name', 'taskStage:id,name,color,complete'])
            ->latest()
            ->get();

        $personalTasks->each(function ($task) {
            $task->parsed_due_date = $this->dueDate($task->duration);
        });

        $completedTasks = $personalTasks->filter(function($task) {
            return $task->taskStage && $task->taskStage->complete;
        })->count();

        $pendingTasks = $personalTasks->count() - $completedTasks;
        $overdueTasks = $personalTasks->filter(function($task) {
            return $task->parsed_due_date && $task->parsed_due_date->lt(Carbon::today()) && (!$task->taskStage || !$task->taskStage->complete);
        })->count();

        // Task priority breakdown
        $taskPriority = [
            ['name' => 'High', 'value' => $personalTasks->where('priority', 'High')->count(), 'color' => '#ef4444'],
            ['name' => 'Medium', 'value' => $personalTasks->where('priority', 'Medium')->count(), 'color' => '#f59e0b'],
            ['name' => 'Low', 'value' => $personalTasks->where('priority', 'Low')->count(), 'color' => '#10b981']
        ];

        // Use the same personal tasks for project totals and the dashboard cards.
        $tasksByProject = $personalTasks->groupBy('project_id');
        $staffProjects = Project::where('created_by', $creatorId)
            ->where(function ($query) use ($user, $tasksByProject) {
                $query->whereIn('id', $tasksByProject->keys())
                    ->orWhereHas('teamMembers', fn ($members) => $members->where('users.id', $user->id));
            })
            ->get()
            ->map(function ($project) use ($tasksByProject) {
                $projectTasks = $tasksByProject->get($project->id, collect());
                $completedProjectTasks = $projectTasks->filter(fn ($task) => $task->taskStage && $task->taskStage->complete)->count();

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'total_tasks' => $projectTasks->count(),
                    'completed_tasks' => $completedProjectTasks,
                    'progress' => $projectTasks->count() > 0 ? round(($completedProjectTasks / $projectTasks->count()) * 100) : 0,
                    'status' => $project->status,
                ];
            });

        // Latest 6 assigned tasks
        $latestTasks = $personalTasks->take(6)->map(function($task) {
            return [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority ?? 'Medium',
                'project' => $task->project->name ?? 'No Project',
                'stage' => $task->taskStage->name ?? 'No Stage',
                'stage_color' => $task->taskStage->color ?? null,
                'due_date' => $task->parsed_due_date ? $task->parsed_due_date->format('M d, Y') : null,
                'created_at' => $task->created_at ? $task->created_at->format('M d, Y') : '',
                'is_completed' => $task->taskStage ? (bool) $task->taskStage->complete : false
            ];
        });

        // Today's tasks
        $todayTasks = $personalTasks->filter(function($task) {
            return $task->parsed_due_date && $task->parsed_due_date->isToday();
        })->values()->map(function($task) {
            return [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority ?? 'Medium',
                'project' => $task->project->name ?? 'No Project',
                'stage' => $task->taskStage->name ?? 'No Stage',
                'stage_color' => $task->taskStage->color ?? null,
                'due_date' => $task->parsed_due_date ? $task->parsed_due_date->format('M d, Y') : null,
                'is_completed' => $task->taskStage ? (bool) $task->taskStage->complete : false
            ];
        });

        return Inertia::render('Taskly/Dashboard/StaffDashboard', [
            'stats' => [
                'total_tasks' => $personalTasks->count() > 0 ? $personalTasks->count() : 0,
                'completed_tasks' => $completedTasks,
                'pending_tasks' => $pendingTasks > 0 ? $pendingTasks : 0,
                'overdue_tasks' => $overdueTasks,
                'completion_rate' => $personalTasks->count() > 0 ? round(($completedTasks / $personalTasks->count()) * 100) : 0
            ],
            'todayTasks' => $todayTasks,
            'latestTasks' => $latestTasks,
            'taskPriority' => $taskPriority,
            'staffProjects' => $staffProjects
        ]);
    }

    private function assigneeIds($value): array
    {
        if (!is_array($value)) {
            $raw = trim((string) $value);
            $decoded = json_decode($raw, true);
            $value = is_array($decoded) ? $decoded : explode(',', is_string($decoded) ? $decoded : $raw);
        }

        $value = array_map(fn ($id) => is_string($id) ? trim($id) : $id, $value);

        return array_values(array_unique(array_map('intval', array_filter($value, fn ($id) =>
            (is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0
        ))));
    }

    private function dueDate(?string $duration): ?Carbon
    {
        $parts = explode(' - ', $duration ?? '');
        $date = trim(end($parts));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('!Y-m-d', $date);
            return $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function month(int $monthsAgo): Carbon
    {
        return Carbon::now()->startOfMonth()->subMonths($monthsAgo);
    }
}
