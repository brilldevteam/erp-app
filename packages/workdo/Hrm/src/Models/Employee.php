<?php

namespace Workdo\Hrm\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Designation;

class Employee extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'date_of_birth',
        'gender',
        'shift',
        'date_of_joining',
        'employment_type',
        'passport_number',
        'nationality_code',
        'address_line_1',
        'address_line_2',
        'city',
        'state',
        'country',
        'postal_code',
        'country_code',
        'zone_number',
        'street_number',
        'building_number',
        'street_name',
        'district',
        'secondary_number',
        'qid_number',
        'saudi_identity_number',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_number',
        'bank_name',
        'account_holder_name',
        'account_number',
        'bank_identifier_code',
        'bank_branch',
        'tax_payer_id',
        'basic_salary',
        'hours_per_day',
        'days_per_week',
        'rate_per_hour',
        'user_id',
        'branch_id',
        'department_id',
        'designation_id',
        'creator_id',
        'created_by',
        'biometric_emp_id',
        'work_schedule',
    ];

    public function getEmployeeEmailAttribute()
    {
        if (!$this->relationLoaded('user')) {
            $this->load('user');
        }
        return $this->user->email ?? null;
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_of_joining' => 'date',
            'work_schedule' => 'json'
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function designation()
    {
        return $this->belongsTo(Designation::class);
    }

    public function shiftData()
    {
        return $this->belongsTo(Shift::class, 'shift', 'id');
    }

    public function rotas()
    {
        return $this->hasMany('Workdo\Rotas\Models\Rota', 'user_id', 'user_id');
    }

    protected $appends = ['shift_name'];

    public function getShiftNameAttribute()
    {
        return $this->shiftData?->shift_name ?? null;
    }

    public static function generateEmployeeId()
    {
        $prefix = 'EMP';
        $year = date('Y');
        $lastEmployee = self::where('employee_id', 'like', $prefix . $year . '%')
            ->where('created_by', creatorId())
            ->orderBy('employee_id', 'desc')
            ->first();

        if ($lastEmployee) {
            $lastNumber = (int) substr($lastEmployee->employee_id, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . $year . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }
}
