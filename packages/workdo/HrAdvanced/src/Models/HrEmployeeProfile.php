<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Services\Auditable;

class HrEmployeeProfile extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const STATUSES = ['working', 'on_leave', 'absconded', 'under_cancellation', 'cancelled', 'transferred'];

    /** Statuses of people who have left (their record is kept, but they are not current staff in headcounts, expiry and custody figures). */
    public const FORMER = ['cancelled', 'transferred'];

    /** Restrict a query on `employees` (given alias) to current staff: no profile, or a profile whose status is not a former-staff status. */
    public static function whereCurrentStaff(\Illuminate\Database\Query\Builder $query, string $alias = 'e'): \Illuminate\Database\Query\Builder
    {
        return $query->whereNotExists(function ($q) use ($alias) {
            $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('hra_employee_profiles as cs')
                ->whereColumn('cs.employee_id', $alias . '.id')->whereIn('cs.status', self::FORMER);
        });
    }

    protected $table = 'hra_employee_profiles';

    protected $fillable = [
        'employee_id', 'name_ar', 'file_no', 'salary_no', 'status', 'exit_permission', 'notes', 'superior_employee_id',
        'grade_id', 'establishment_id', 'work_location_id', 'job_title_id', 'id_profession_id', 'nationality_id',
        'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance',
        'contract_salary', 'salary_as_per_contract', 'last_contract_date', 'probation_end_date', 'old_salary', 'last_increment_date', 'increment_amount',
        'education', 'nda_signed', 'nda_date', 'last_vacation_date', 'last_rejoin_date', 'annual_leave_days',
        'air_ticket_destination', 'air_ticket_as_per_contract', 'iban', 'photo_path',
    ];

    protected $casts = [
        'accommodation_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'other_allowance' => 'decimal:2',
        'mobile_allowance' => 'decimal:2',
        'contract_salary' => 'decimal:2',
        'old_salary' => 'decimal:2',
        'increment_amount' => 'decimal:2',
        'salary_as_per_contract' => 'boolean',
        'nda_signed' => 'boolean',
        'air_ticket_as_per_contract' => 'boolean',
        'last_contract_date' => 'date',
        'probation_end_date' => 'date',
        'last_increment_date' => 'date',
        'nda_date' => 'date',
        'last_vacation_date' => 'date',
        'last_rejoin_date' => 'date',
    ];

    /** Fields whose audit values are stored masked. */
    public function auditSensitiveFields(): array
    {
        return ['iban', 'contract_salary', 'old_salary', 'increment_amount', 'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance'];
    }

    public function auditEmployeeId(): ?int
    {
        return $this->employee_id;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function superior()
    {
        return $this->belongsTo(Employee::class, 'superior_employee_id');
    }

    public function establishment()
    {
        return $this->belongsTo(HrEstablishment::class, 'establishment_id');
    }

    public function grade()
    {
        return $this->belongsTo(HrMaster::class, 'grade_id');
    }

    public function workLocation()
    {
        return $this->belongsTo(HrMaster::class, 'work_location_id');
    }

    public function jobTitle()
    {
        return $this->belongsTo(HrMaster::class, 'job_title_id');
    }

    public function idProfession()
    {
        return $this->belongsTo(HrMaster::class, 'id_profession_id');
    }

    public function nationality()
    {
        return $this->belongsTo(HrMaster::class, 'nationality_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    // ---- calculated, never stored ----

    public function getAgeAttribute(): ?int
    {
        $dob = $this->employee?->date_of_birth;
        return $dob ? \Carbon\Carbon::parse($dob)->age : null;
    }

    /** Completed years plus fraction (1 decimal) from joining date to today. */
    public function getServiceYearsAttribute(): ?float
    {
        $join = $this->employee?->date_of_joining;
        if (!$join) {
            return null;
        }
        $join = \Carbon\Carbon::parse($join)->startOfDay();
        if ($join->isFuture()) {
            return 0.0;
        }
        return round($join->diffInDays(now()->startOfDay()) / 365.25, 1);
    }

    /** Basic salary (Hrm employees.basic_salary) + the four allowances. */
    public function getTotalSalaryAttribute(): float
    {
        return round(
            (float) ($this->employee?->basic_salary ?? 0)
            + (float) $this->accommodation_allowance
            + (float) $this->transport_allowance
            + (float) $this->other_allowance
            + (float) $this->mobile_allowance,
            2
        );
    }

    /** Last increment as % of the salary it was applied to (old_salary). Null when it cannot be worked out. */
    public function getIncrementPercentageAttribute(): ?float
    {
        $old = (float) $this->old_salary;
        if ($old <= 0 || $this->increment_amount === null) {
            return null;
        }
        return round(((float) $this->increment_amount / $old) * 100, 2);
    }
}
