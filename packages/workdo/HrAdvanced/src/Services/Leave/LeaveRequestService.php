<?php

namespace Workdo\HrAdvanced\Services\Leave;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeaveHandoverItem;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrMaster;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Creates leave requests. The base record is Hrm's leave_applications row (status pending; its employee_id is the employee's
 * users.id, so Hrm payroll and calendar keep working) plus an hra_leave_details sidecar keyed by employees.id.
 * Everything runs in one transaction with the employee row locked. Rule failures throw ValidationException (field => message).
 */
class LeaveRequestService
{
    /** Kinds where a handover person is mandatory. */
    public const HANDOVER_REQUIRED = ['annual', 'business'];
    /** Kinds that need the leave conditions accepted by the employee. */
    public const CONDITIONS_REQUIRED = ['annual'];
    /** Kinds that never put the employee "on leave" and have no re-joining step. */
    public const NO_REJOIN = ['undertime'];

    public function __construct(
        private LeavePolicyResolver $policies,
        private LeaveBalanceService $balances,
        private LeaveDays $days,
    ) {
    }

    /**
     * @param array $data employee_id, kind, start_date, end_date, is_half_day?, half_day_type?, reason?, handover_to_employee_id?, handover_items?: [{label, department?}],
     *                    last_working_day?, destination_country?, destination_airport_id?, address_abroad?, phone_abroad?, address_local?, phone_local?,
     *                    ticket_option?, ticket_allowance_amount?, conditions_accepted?, undertime_hours?, with_permission?
     * @return array{detail: HrLeaveDetail, warnings: string[]}
     */
    public function create(int $companyId, ?User $actor, array $data, ?UploadedFile $certificate = null): array
    {
        $storedPath = null;
        try {
            return DB::transaction(function () use ($companyId, $actor, $data, $certificate, &$storedPath) {
                $employee = Employee::where('created_by', $companyId)->where('id', (int) ($data['employee_id'] ?? 0))->lockForUpdate()->first();
                if (!$employee) {
                    throw ValidationException::withMessages(['employee_id' => __('The selected employee is not valid.')]);
                }
                $employeeUser = $employee->user_id ? User::where('id', $employee->user_id)->where('created_by', $companyId)->first() : null;
                if (!$employeeUser) {
                    throw ValidationException::withMessages(['employee_id' => __('This employee has no user account, so leave cannot be booked.')]);
                }

                $plan = $this->plan($companyId, $employee, $data, null, $certificate !== null);

                if ($certificate) {
                    $storedPath = app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->store($certificate, 'hr-advanced/' . $companyId . '/leave');
                }

                /** @var HrLeavePolicy $policy */
                $policy = $plan['policy'];
                $application = new LeaveApplication();
                $application->fill([
                    'employee_id' => $employeeUser->id,
                    'leave_type_id' => $policy->leave_type_id,
                    'start_date' => $plan['start']->toDateString(),
                    'end_date' => $plan['end']->toDateString(),
                    // Hrm's total_days is an integer column: round up here, the exact figure (halves) lives in hra_leave_details.days.
                    'total_days' => (int) ceil(max($plan['days'], $plan['kind'] === 'undertime' ? 1 : 0)),
                    'reason' => (string) ($data['reason'] ?? ''),
                    'status' => 'pending',
                    // Undertime is part of a day: Hrm payroll treats a half-day leave as "away half the day, still expected to clock".
                    'is_half_day' => $plan['half'] || $plan['kind'] === 'undertime',
                    'half_day_type' => $plan['half'] ? ($data['half_day_type'] ?? 'after') : ($plan['kind'] === 'undertime' ? 'after' : null),
                    'creator_id' => $actor?->id ?? $companyId,
                    'created_by' => $companyId,
                ]);
                $application->save();

                $detail = HrLeaveDetail::createForCompany($companyId, [
                    'leave_application_id' => $application->id,
                    'employee_id' => $employee->id,
                    'kind' => $plan['kind'],
                    'state' => 'requested',
                    'policy_id' => $policy->id,
                    'days' => $plan['days'],
                    'excess_annual_days' => $plan['excess'],
                    'handover_to_employee_id' => $plan['handover']?->id,
                    'last_working_day' => $data['last_working_day'] ?? null,
                    'destination_country' => $data['destination_country'] ?? null,
                    'destination_airport_id' => $plan['airport_id'],
                    'address_abroad' => $data['address_abroad'] ?? null,
                    'phone_abroad' => $data['phone_abroad'] ?? null,
                    'address_local' => $data['address_local'] ?? null,
                    'phone_local' => $data['phone_local'] ?? null,
                    'ticket_option' => $plan['ticket_option'],
                    'ticket_allowance_amount' => $plan['ticket_option'] === 'allowance' ? ($data['ticket_allowance_amount'] ?? null) : null,
                    'conditions_accepted_at' => !empty($data['conditions_accepted']) ? now() : null,
                    'medical_certificate_path' => $storedPath,
                    'medical_certificate_name' => $certificate ? $this->safeName($certificate->getClientOriginalName()) : null,
                    'undertime_hours' => $plan['kind'] === 'undertime' ? $data['undertime_hours'] : null,
                    'with_permission' => $plan['kind'] === 'local' && array_key_exists('with_permission', $data) ? (bool) $data['with_permission'] : null,
                    'expiry_snapshot' => $plan['snapshot'],
                ], $actor?->id);

                foreach ((array) ($data['handover_items'] ?? []) as $item) {
                    $label = trim((string) ($item['label'] ?? ''));
                    if ($label === '') {
                        continue;
                    }
                    HrLeaveHandoverItem::createForCompany($companyId, [
                        'leave_application_id' => $application->id, 'label' => mb_substr($label, 0, 150),
                        'department' => isset($item['department']) ? mb_substr(trim((string) $item['department']), 0, 150) : null,
                    ], $actor?->id);
                }

                return ['detail' => $detail, 'warnings' => $plan['warnings']];
            });
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('local')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Validates a request against the policy without saving anything. Used by create() and by the form preview.
     * $preview = true skips the form-completeness rules (attachment, reason, handover, conditions, ticket) the form has not reached yet.
     * @return array{kind:string, policy:HrLeavePolicy, start:Carbon, end:Carbon, days:float, half:bool, excess:float, handover:?Employee,
     *               airport_id:?int, ticket_option:string, snapshot:array, warnings:string[], available:?float, annual_available:?float}
     */
    public function plan(int $companyId, Employee $employee, array $data, ?int $exceptApplicationId = null, bool $hasCertificate = false, bool $preview = false): array
    {
        $errors = [];
        $warnings = [];
        $kind = (string) ($data['kind'] ?? '');
        if (!in_array($kind, HrLeavePolicy::KINDS, true)) {
            throw ValidationException::withMessages(['kind' => __('Choose a leave type.')]);
        }
        $this->policies->ensureDefaults($companyId);
        $policy = $this->policies->forEmployee($companyId, $employee->id, $kind);
        if (!$policy || !$policy->leave_type_id) {
            throw ValidationException::withMessages(['kind' => __('No leave policy is set up for this leave type.')]);
        }
        try {
            $start = Carbon::parse((string) ($data['start_date'] ?? ''))->startOfDay();
            $end = Carbon::parse((string) ($data['end_date'] ?? $data['start_date'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['start_date' => __('The dates are not valid.')]);
        }
        if ($end->lt($start)) {
            throw ValidationException::withMessages(['end_date' => __('The end date cannot be before the start date.')]);
        }

        // Female only (maternity).
        if ($policy->female_only && strcasecmp(trim((string) $employee->gender), 'female') !== 0) {
            $errors['kind'] = __('This leave type is for female employees only.');
        }

        // Half day / undertime.
        $half = !empty($data['is_half_day']);
        if ($half && !$policy->half_day_allowed) {
            $errors['is_half_day'] = __('Half days are not allowed for this leave type.');
        }
        if ($half || $kind === 'undertime') {
            $end = $start->copy();
        }
        if ($kind === 'undertime') {
            $hours = (float) ($data['undertime_hours'] ?? 0);
            if ($hours <= 0 || $hours > 24) {
                $errors['undertime_hours'] = __('Enter the undertime hours (more than 0, up to 24).');
            }
            $days = 0.0;
        } elseif ($half) {
            $days = 0.5;
        } else {
            $days = (float) $this->days->count($companyId, $start, $end, $policy->day_basis);
            if ($days <= 0) {
                $errors['start_date'] = __('The selected dates contain no counted days.');
            }
        }

        // Overlap with another pending/approved leave of the same person (Hrm leave applications, including history).
        $overlap = LeaveApplication::where('created_by', $companyId)->where('employee_id', $employee->user_id)->whereIn('status', ['pending', 'approved'])
            ->when($exceptApplicationId, fn ($q) => $q->where('id', '!=', $exceptApplicationId))
            ->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $start->toDateString())->first();
        if ($overlap) {
            $errors['start_date'] = __('Leave already exists for overlapping dates from :from to :to.', ['from' => $overlap->start_date->format('Y-m-d'), 'to' => $overlap->end_date->format('Y-m-d')]);
        }

        $live = fn () => HrLeaveDetail::forCompany($companyId)->where('employee_id', $employee->id)->where('kind', $kind)->whereIn('state', ['requested', 'approved', 'ended'])
            ->when($exceptApplicationId, fn ($q) => $q->where('leave_application_id', '!=', $exceptApplicationId));
        if ($policy->once_in_service && $live()->exists()) {
            $errors['kind'] = __('This leave type can be taken only once in service and the employee already has one.');
        }
        if ($policy->max_requests_per_year !== null) {
            $used = $live()->whereHas('application', fn ($q) => $q->whereYear('start_date', $start->year))->count();
            if ($used >= (int) $policy->max_requests_per_year) {
                $errors['kind'] = __('The yearly limit of :n request(s) for this leave type is reached.', ['n' => $policy->max_requests_per_year]);
            }
        }

        // Cap per request; emergency days above the cap come off the annual balance.
        $excess = 0.0;
        if ($policy->max_days_per_request !== null && $days > (float) $policy->max_days_per_request) {
            if ($policy->excess_from_annual) {
                $excess = round($days - (float) $policy->max_days_per_request, 2);
                $warnings[] = 'excess_from_annual';
            } else {
                $errors['end_date'] = __('This leave type allows at most :n days per request.', ['n' => rtrim(rtrim((string) $policy->max_days_per_request, '0'), '.')]);
            }
        }

        if (!$preview && $policy->requires_attachment && !$hasCertificate) {
            $errors['medical_certificate'] = __('A medical certificate is required for this leave type.');
        }
        if (!$preview && $policy->requires_reason && trim((string) ($data['reason'] ?? '')) === '') {
            $errors['reason'] = __('A reason is required for this leave type.');
        }

        // Handover person: another active employee of the same company.
        $handover = null;
        if (!empty($data['handover_to_employee_id'])) {
            $handover = Employee::where('created_by', $companyId)->where('id', (int) $data['handover_to_employee_id'])->first();
            $handoverUser = $handover?->user_id ? User::where('id', $handover->user_id)->where('created_by', $companyId)->first() : null;
            $status = $handover ? HrEmployeeProfile::forCompany($companyId)->where('employee_id', $handover->id)->value('status') : null;
            if (!$handover || $handover->id === $employee->id || !$handoverUser || (int) $handoverUser->is_disable === 1 || in_array($status, ['cancelled', 'transferred', 'absconded', 'under_cancellation', 'on_leave'], true)) {
                $errors['handover_to_employee_id'] = __('Choose another active employee of this company to hand over to.');
                $handover = null;
            }
        } elseif (!$preview && in_array($kind, self::HANDOVER_REQUIRED, true)) {
            $errors['handover_to_employee_id'] = __('A handover person is required for this leave type.');
        }
        if (!$preview && in_array($kind, self::CONDITIONS_REQUIRED, true) && empty($data['conditions_accepted'])) {
            $errors['conditions_accepted'] = __('The leave conditions must be accepted.');
        }

        // Ticket option follows the policy's ticket mode.
        $ticket = (string) ($data['ticket_option'] ?? 'none');
        $allowed = match ($policy->ticket_mode) {
            'none' => ['none'],
            'company' => ['company', 'not_required'],
            'allowance' => ['allowance', 'not_required'],
            default => ['company', 'allowance', 'not_required'],
        };
        if ($policy->ticket_mode === 'none') {
            $ticket = 'none';
        } elseif (!$preview && !in_array($ticket, $allowed, true)) {
            $errors['ticket_option'] = __('Choose a ticket option.');
        }

        $airportId = null;
        if (!empty($data['destination_airport_id'])) {
            $airportId = HrMaster::forCompany($companyId)->where('type', 'airport')->where('id', (int) $data['destination_airport_id'])->value('id');
            if (!$airportId) {
                $errors['destination_airport_id'] = __('The selected airport is not valid.');
            }
        }

        // Balance. Pending requests count against the balance. NULL entitlement = check skipped, flagged "policy not set".
        $available = null;
        $annualAvailable = null;
        if ($kind !== 'undertime' && $days > 0) {
            $available = $this->balances->available($companyId, $employee->id, $policy, $kind, $start->year, $exceptApplicationId);
            $own = round($days - $excess, 2);
            if ($policy->entitlement_days_per_year === null) {
                $warnings[] = 'policy_not_set';
            } elseif ($available !== null && $own > $available) {
                $errors['start_date'] = __('Insufficient leave balance. Available: :available days, requested: :requested days.', ['available' => $available, 'requested' => $own]);
            }
            if ($excess > 0) {
                $annualPolicy = $this->policies->forEmployee($companyId, $employee->id, 'annual');
                $annualAvailable = $this->balances->available($companyId, $employee->id, $annualPolicy, 'annual', $start->year, $exceptApplicationId);
                if ($annualAvailable !== null && $excess > $annualAvailable) {
                    $errors['end_date'] = __('The days above the limit come off the annual balance, which is not enough. Available: :available days.', ['available' => $annualAvailable]);
                }
            }
        }

        $snapshot = $this->expirySnapshot($companyId, $employee->id);
        foreach ($snapshot as $code => $info) {
            if (!empty($info['expiry_date']) && $info['expiry_date'] <= $end->toDateString() && $kind !== 'undertime') {
                $warnings[] = 'expiry_overlap:' . $code;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'kind' => $kind, 'policy' => $policy, 'start' => $start, 'end' => $end, 'days' => $days, 'half' => $half, 'excess' => $excess,
            'handover' => $handover, 'airport_id' => $airportId, 'ticket_option' => $ticket, 'snapshot' => $snapshot,
            'warnings' => $warnings, 'available' => $available, 'annual_available' => $annualAvailable,
        ];
    }

    /** Current QID and passport: masked number and expiry at this moment. Numbers are always masked, never stored in clear. */
    public function expirySnapshot(int $companyId, int $employeeId): array
    {
        $out = [];
        foreach (['qid', 'passport'] as $code) {
            $typeId = HrDocumentType::forCompany($companyId)->where('code', $code)->value('id');
            $doc = $typeId ? HrDocument::forCompany($companyId)->current()->where('employee_id', $employeeId)->where('document_type_id', $typeId)->first() : null;
            $out[$code] = $doc ? ['document_id' => $doc->id, 'number' => SensitiveDataMasker::mask($doc->number), 'expiry_date' => $doc->expiry_date?->format('Y-m-d')] : null;
        }

        return $out;
    }

    /** The handover person (their user) or anyone who may edit leave confirms the handover. */
    public function confirmHandover(HrLeaveDetail $detail, User $actor, bool $canEdit): HrLeaveDetail
    {
        $handoverUserId = $detail->handoverTo?->user_id;
        if (!$canEdit && (!$handoverUserId || (int) $handoverUserId !== (int) $actor->id)) {
            throw ValidationException::withMessages(['handover' => __('Only the person named for the handover can confirm it.')]);
        }
        if (!$detail->handover_to_employee_id) {
            throw ValidationException::withMessages(['handover' => __('No handover person was named on this request.')]);
        }
        if (!in_array($detail->state, ['requested', 'approved'], true)) {
            throw ValidationException::withMessages(['handover' => __('This leave is no longer open, so the handover cannot be confirmed.')]);
        }
        if ($detail->handover_confirmed_at === null) {
            $detail->forceFill(['handover_confirmed_at' => now(), 'handover_confirmed_by' => $actor->id])->save();
        }

        return $detail;
    }

    private function safeName(?string $name): string
    {
        $name = basename(str_replace('\\', '/', (string) $name));

        return mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name) ?: 'file', 0, 150);
    }
}
