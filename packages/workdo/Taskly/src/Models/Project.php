<?php

namespace Workdo\Taskly\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Models\User;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'category',
        'description',
        'property_information',
        'budget',
        'start_date',
        'end_date',
        'status',
        'creator_id',
        'created_by',
    ];

    public function teamMembers()
    {
        return $this->belongsToMany(User::class, 'project_users');
    }

    public function clients()
    {
        return $this->belongsToMany(User::class, 'project_clients', 'project_id', 'client_id');
    }

    public function milestones()
    {
        return $this->hasMany(\Workdo\Taskly\Models\ProjectMilestone::class);
    }

    public function tasks()
    {
        return $this->hasMany(\Workdo\Taskly\Models\ProjectTask::class);
    }

    public function bugs()
    {
        return $this->hasMany(\Workdo\Taskly\Models\ProjectBug::class);
    }

    public function activityLogs()
    {
        return $this->hasMany(\Workdo\Taskly\Models\ActivityLog::class);
    }

    public function files()
    {
        return $this->hasMany(\Workdo\Taskly\Models\ProjectFile::class);
    }

    public function contracts()
    {
        return $this->hasMany(ProjectContract::class);
    }

    public function scopeAccessibleTo($query, User $user)
    {
        $query->where('created_by', creatorId());

        if ($user->can('manage-any-project')) {
            return $query;
        }

        if ($user->can('manage-own-project')) {
            return $query->where(function ($subQuery) use ($user) {
                $subQuery->where('creator_id', $user->id)
                    ->orWhereHas('teamMembers', fn ($teamQuery) => $teamQuery->where('users.id', $user->id));
            });
        }

        return $query->whereRaw('1 = 0');
    }

    protected function casts(): array
    {
        return [
            'budget' => 'decimal:2',
            'start_date' => 'date',
            'end_date' => 'date',
            'property_information' => 'array',
        ];
    }

    public static function GivePermissionToRoles($role_id = null, $rolename = null)
    {
        $staff_permission = [
            'manage-project-dashboard',
            'manage-project',
            'view-project',
            'manage-own-project',
            'manage-project-task',
            'manage-own-project-task',
            'view-project-task',
            'create-project-task',
            'edit-project-task',
            'manage-project-task-comments',
            'create-project-task-comments',
            'manage-project-subtask',
            'create-project-subtask',
            'manage-project-bug',
            'manage-own-project-bug',
            'manage-project-contractors',
            'view-project-bug',
            'manage-project-bug-comments',
            'create-project-bug-comments',
            'manage-project-milestone',
            'view-project-milestone',
        ];

        $client_permission = [
            'manage-project-dashboard',
            'manage-project',
            'view-project',
            'manage-own-project',
            'manage-project-task',
            'manage-own-project-task',
            'manage-project-bug',
            'manage-own-project-bug',
            'manage-project-payments',
            'manage-own-project-payments',
            'view-project-payments',
        ];
        if ($rolename == 'staff') {
            $roles_v = Role::where('name', 'staff')->where('id', $role_id)->first();
            foreach ($staff_permission as $permission_v) {
                $permission = Permission::where('name', $permission_v)->first();
                if (!empty($permission)) {
                    if (!$roles_v->hasPermissionTo($permission_v)) {
                        $roles_v->givePermissionTo($permission);
                    }
                }
            }
        }

        if ($rolename == 'client') {
            $roles_v = Role::where('name', 'client')->where('id', $role_id)->first();
            foreach ($client_permission as $permission_v) {
                $permission = Permission::where('name', $permission_v)->first();
                if (!empty($permission)) {
                    if (!$roles_v->hasPermissionTo($permission_v)) {
                        $roles_v->givePermissionTo($permission);
                    }
                }
            }
        }
    }
}
