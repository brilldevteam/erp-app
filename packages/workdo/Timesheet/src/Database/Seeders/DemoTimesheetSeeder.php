<?php

namespace Workdo\Timesheet\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectTask;
use Workdo\Timesheet\Models\Timesheet;
use App\Models\User;
use Carbon\Carbon;

class DemoTimesheetSeeder extends Seeder
{
    public function run($userId): void
    {
        if (empty($userId)) {
            return;
        }

        $users = User::where('created_by', $userId)
                    ->whereHas('roles', fn($q) => $q->where('name', 'staff'))
                    ->pluck('id')
                    ->toArray();
        if (empty($users)) {
            return;
        }

        $projects     = [];
        $projectTasks = [];

        if (\Schema::hasTable('projects')) {
            try {
                if (module_is_active('Taskly', $userId)) {
                    $projectsCollection = Project::where('created_by', $userId)->get();
                    $projects           = $projectsCollection->pluck('id')->toArray();

                    if (class_exists('\Workdo\Taskly\Models\ProjectTask') && \Schema::hasTable('project_tasks') && !empty($projects)) {
                        $tasksCollection = ProjectTask::whereIn('project_id', $projects)->get();
                        foreach ($tasksCollection as $task) {
                            $projectTasks[$task->project_id][] = $task->id;
                        }
                    }
                }
            } catch (\Exception $e) {
                // Module not available
            }
        }

        $manualNotes = [
            'Meeting with client',
            'Documentation work',
            'Training session',
            'Administrative tasks',
            'Research and analysis',
            'Team collaboration',
            'Planning activities',
        ];

        $clockNotes = [
            'Clock in/out attendance',
            'Regular office hours',
            'Full day attendance',
            'Standard work hours',
        ];

        $hasHrm    = module_is_active('Hrm', $userId);
        $hasTaskly = !empty($projects);

        // Determine types available
        $types = ['manual'];
        if ($hasTaskly) $types[] = 'project';
        if ($hasHrm)    $types[] = 'clock_in_out';

        // Build working days array
        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd   = Carbon::now()->endOfMonth();

        // HRM ON: get working_days setting, holidays
        $workingDayNumbers = null;
        $holidayDates      = [];
        if ($hasHrm) {
            $settings          = getCompanyAllSetting($userId);
            $workingDayNumbers = json_decode($settings['working_days'] ?? '[1,2,3,4,5]', true);

            if (\Schema::hasTable('holidays')) {
                try {
                    $holidayDates = \Workdo\Hrm\Models\Holiday::where('created_by', $userId)
                        ->where('start_date', '<=', $monthEnd->format('Y-m-d'))
                        ->where('end_date', '>=', $monthStart->format('Y-m-d'))
                        ->get()
                        ->flatMap(function ($h) {
                            $dates = [];
                            $d = $h->start_date->copy();
                            while ($d->lte($h->end_date)) {
                                $dates[] = $d->format('Y-m-d');
                                $d->addDay();
                            }
                            return $dates;
                        })
                        ->toArray();
                } catch (\Exception $e) {}
            }
        }

        // Build all valid working days of the month
        $allDays = [];
        $current = $monthStart->copy();
        while ($current->lte($monthEnd)) {
            $dateStr  = $current->format('Y-m-d');
            $dayOfWeek = (int) $current->format('N'); // 1=Mon ... 7=Sun

            if ($hasHrm) {
                // HRM ON: skip if not in working_days setting or is a holiday
                if (!in_array($dayOfWeek, $workingDayNumbers ?? [1,2,3,4,5])) {
                    $current->addDay();
                    continue;
                }
                if (in_array($dateStr, $holidayDates)) {
                    $current->addDay();
                    continue;
                }
            } else {
                // HRM OFF: skip Sunday only
                if ($dayOfWeek === 7) {
                    $current->addDay();
                    continue;
                }
            }

            $allDays[] = $dateStr;
            $current->addDay();
        }

        if (empty($allDays)) {
            return;
        }

        // HRM ON: pre-load approved leaves per user
        $approvedLeaves = []; // [user_id => [date, date, ...]]
        if ($hasHrm && \Schema::hasTable('leave_applications')) {
            try {
                $leaves = \Workdo\Hrm\Models\LeaveApplication::where('created_by', $userId)
                    ->where('status', 'approved')
                    ->where('start_date', '<=', $monthEnd->format('Y-m-d'))
                    ->where('end_date', '>=', $monthStart->format('Y-m-d'))
                    ->get();

                foreach ($leaves as $leave) {
                    $d = $leave->start_date->copy();
                    while ($d->lte($leave->end_date)) {
                        $approvedLeaves[$leave->employee_id][] = $d->format('Y-m-d');
                        $d->addDay();
                    }
                }
            } catch (\Exception $e) {}
        }

        foreach ($users as $user) {
            foreach ($allDays as $dateStr) {
                // HRM ON: skip approved leave days for this user
                if ($hasHrm && isset($approvedLeaves[$user]) && in_array($dateStr, $approvedLeaves[$user])) {
                    continue;
                }

                $exists = Timesheet::where('user_id', $user)->where('date', $dateStr)->exists();
                if ($exists) continue;

                $date = Carbon::parse($dateStr);
                $type = $types[array_rand($types)];

                $data = [
                    'type'       => $type,
                    'hours'      => rand(4, 9),
                    'minutes'    => [0, 15, 30, 45][array_rand([0, 15, 30, 45])],
                    'user_id'    => $user,
                    'date'       => $dateStr,
                    'creator_id' => $user,
                    'created_by' => $userId,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];

                if ($type === 'project') {
                    $selectedProject = $projects[array_rand($projects)];
                    $selectedTask    = isset($projectTasks[$selectedProject])
                        ? $projectTasks[$selectedProject][array_rand($projectTasks[$selectedProject])]
                        : null;

                    $taskNotes = 'Project work';
                    if ($selectedTask) {
                        try {
                            $task      = ProjectTask::find($selectedTask);
                            $taskNotes = $task ? ($task->title ?? $task->description ?? 'Project task work') : 'Project task work';
                        } catch (\Exception $e) {
                            $taskNotes = 'Project task work';
                        }
                    }

                    $data['project_id'] = $selectedProject;
                    $data['task_id']    = $selectedTask;
                    $data['notes']      = $taskNotes;

                } elseif ($type === 'clock_in_out') {
                    $data['hours'] = rand(7, 9);
                    $data['notes'] = $clockNotes[array_rand($clockNotes)];

                } else {
                    $data['notes'] = $manualNotes[array_rand($manualNotes)];
                }

                Timesheet::create($data);
            }
        }
    }
}
