<?php

namespace Workdo\HrAdvanced\Services\Settlement;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrFormTemplateVersion;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLeaveLedger;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Models\HrSettlementLine;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Exit\ExitEventLogger;
use Workdo\HrAdvanced\Services\Forms\FormSchema;
use Workdo\HrAdvanced\Services\Leave\LeaveBalanceService;
use Workdo\HrAdvanced\Services\Leave\LeavePolicyResolver;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * Final settlement of an exit case.
 *
 * Lines (hra_settlement_lines): salary (information only: payroll pays the salary), leave payout (from the leave ledger), end of service,
 * ticket / additions (HR types them), outstanding loans (one deduction line per open loan), charges for damaged or missing clearance items
 * (priced items of the clearance form, or typed by HR) and manual deductions. Direction comes from the line kind, never from the browser.
 * Totals and the net are recomputed from the lines on every change. net = leave + end of service + ticket + additions - loans - charges -
 * deductions; negative means the employee owes the company.
 *
 * Life: draft -> calculated -> in_approval (locked) -> approved -> posted. Approval = chain `final_settlement` (subject `settlement`).
 * Return = back to calculated (editable); reject = void. Posting (once, idempotent) creates payroll items (payments and deductions with
 * post_to_payroll), moves the open loans into the settlement, archives the PDF and files it as an employee document.
 */
class SettlementService
{
    public const CHAIN = 'final_settlement';
    private const PAYMENT_KINDS = ['salary', 'leave', 'eos', 'ticket', 'addition'];
    private const MAX_AMOUNT = 9999999.99;

    public function __construct(
        private MoneyBridge $money,
        private LeaveBalanceService $balances,
        private LeavePolicyResolver $policies,
        private ApprovalEngine $engine,
    ) {
    }

    public static function directionOf(string $kind): string
    {
        return in_array($kind, self::PAYMENT_KINDS, true) ? 'payment' : 'deduction';
    }

    /** Document number shown on the summary and PDF. */
    public static function numberOf(HrSettlement $settlement): string
    {
        return sprintf('FS-%s-%04d', $settlement->as_of_date?->format('Y') ?? now()->format('Y'), $settlement->id);
    }

    // ------------------------------------------------------------ calculate

    /** Builds or rebuilds the draft settlement of a case. Manual lines and the EOS override survive; calculated lines are rebuilt. */
    public function calculate(HrExitCase $case, ?User $actor = null): HrSettlement
    {
        $companyId = (int) $case->created_by;

        return DB::transaction(function () use ($companyId, $case, $actor) {
            $case = HrExitCase::forCompany($companyId)->lockForUpdate()->findOrFail($case->id);
            if (!in_array($case->status, ['clearance', 'settlement'], true)) {
                throw ValidationException::withMessages(['status' => __('The settlement can be calculated once the exit is approved.')]);
            }
            $employee = Employee::where('created_by', $companyId)->findOrFail($case->employee_id);
            $settlement = HrSettlement::forCompany($companyId)->where('exit_case_id', $case->id)->lockForUpdate()->first();
            if ($settlement && !$settlement->isEditable()) {
                throw ValidationException::withMessages(['status' => __('This settlement is locked.')]);
            }
            $settlement ??= HrSettlement::createForCompany($companyId, [
                'exit_case_id' => $case->id, 'employee_id' => $employee->id, 'status' => 'draft', 'as_of_date' => $case->last_working_day->toDateString(),
            ], $actor?->id);

            $asOf = $case->last_working_day->copy()->startOfDay();
            $basic = round((float) $employee->basic_salary, 2);
            $unpaid = $this->unpaidDays($companyId, $employee->id, $asOf);
            $eos = $this->money->endOfService($companyId, $basic, $employee->date_of_joining, $asOf, $unpaid);
            $leave = $this->leavePayout($companyId, $employee->id, $asOf, $basic);
            $loans = $this->money->openLoans($companyId, $employee->id);
            $charges = $this->clearanceCharges($companyId, $case);

            $eosEffective = $settlement->eos_override_amount !== null ? (float) $settlement->eos_override_amount : (float) $eos['amount'];
            HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->where('is_manual', false)->delete();

            $sort = 0;
            $add = function (string $kind, string $label, float $amount, array $extra = []) use ($companyId, $settlement, $actor, &$sort) {
                HrSettlementLine::createForCompany($companyId, [
                    'settlement_id' => $settlement->id, 'kind' => $kind, 'label' => mb_substr($label, 0, 190), 'amount' => round($amount, 2),
                    'direction' => self::directionOf($kind), 'post_to_payroll' => $kind !== 'salary', 'is_manual' => false, 'sort' => $sort++,
                ] + $extra, $actor?->id);
            };

            $daysInMonth = max(1, $asOf->daysInMonth);
            $salary = round($basic * $asOf->day / $daysInMonth, 2);
            if ($salary > 0) {
                $add('salary', __('Salary to the last working day (paid by payroll)'), $salary);
            }
            if ($leave['amount'] > 0) {
                $add('leave', __('Unused annual leave (:days days)', ['days' => rtrim(rtrim(number_format($leave['days'], 2, '.', ''), '0'), '.')]), $leave['amount']);
            }
            if ($eosEffective > 0) {
                $add('eos', $settlement->eos_override_amount !== null ? __('End of service (amount set by HR)') : __('End of service'), $eosEffective);
            }
            foreach ($loans as $loan) {
                $add('loan', __('Outstanding loan recovery (loan :id)', ['id' => $loan->id]), (float) $loan->balance, ['source_type' => 'loan', 'source_id' => $loan->id]);
            }
            foreach ($charges['priced'] as $charge) {
                $add('charge', $charge['label'], $charge['amount'], ['source_type' => 'clearance_item']);
            }

            $snapshot = [
                'as_of_date' => $asOf->toDateString(), 'joining_date' => $employee->date_of_joining ? Carbon::parse($employee->date_of_joining)->toDateString() : null,
                'basic_salary' => $basic, 'unpaid_days' => $unpaid,
                'eos' => $eos + ['override' => $settlement->eos_override_amount !== null ? (float) $settlement->eos_override_amount : null, 'effective' => round($eosEffective, 2)],
                'leave' => $leave, 'loans' => $loans->map(fn ($l) => ['id' => (int) $l->id, 'balance' => round((float) $l->balance, 2)])->all(),
                'unpriced_clearance_items' => $charges['unpriced'],
                'settings' => [
                    'eos_days_per_year' => MoneySettings::get($companyId, 'eos_days_per_year'), 'eos_month_days' => MoneySettings::get($companyId, 'eos_month_days'),
                    'eos_year_days' => MoneySettings::get($companyId, 'eos_year_days'), 'eos_min_service_days' => MoneySettings::get($companyId, 'eos_min_service_days'),
                    'leave_payout_enabled' => MoneySettings::flag($companyId, 'leave_payout_enabled'),
                    'leave_payout_month_days' => MoneySettings::get($companyId, 'leave_payout_month_days'),
                ],
                'calculated_by' => $actor?->id, 'calculated_at' => now()->toDateTimeString(),
            ];
            $settlement->forceFill([
                'as_of_date' => $asOf->toDateString(), 'basic_salary' => $basic, 'years_of_service' => $eos['years'], 'unpaid_days' => $unpaid,
                'leave_balance_days' => $leave['days'], 'calc_snapshot' => $snapshot, 'status' => 'calculated', 'calculated_at' => now(),
            ])->save();
            $this->recompute($settlement);
            ExitEventLogger::log($case, 'settlement_calculated', $actor, null, ['settlement_id' => $settlement->id]);

            return $settlement->fresh('lines');
        });
    }

    private function unpaidDays(int $companyId, int $employeeId, Carbon $asOf): float
    {
        $taken = (float) HrLeaveLedger::forCompany($companyId)->where('employee_id', $employeeId)->where('bucket', 'unpaid')
            ->whereIn('entry_type', ['taken', 'reversal'])->whereDate('effective_date', '<=', $asOf->toDateString())->sum('days');

        return round(max(0.0, -$taken), 2);
    }

    /** @return array{days: float, raw_days: float, clamped: bool, entitlement_base: float, amount: float, enabled: bool, month_days: float} */
    private function leavePayout(int $companyId, int $employeeId, Carbon $asOf, float $basic): array
    {
        $year = (int) $asOf->format('Y');
        $policy = $this->policies->forEmployee($companyId, $employeeId, 'annual');
        // Same rule as the leave balance check: with no accrual the yearly entitlement is the starting point of the year.
        $base = $policy && $policy->accrual === 'none' && $policy->entitlement_days_per_year !== null ? (float) $policy->entitlement_days_per_year : 0.0;
        $raw = round($base + $this->balances->balance($companyId, $employeeId, 'annual', $year), 2);
        $days = max(0.0, $raw);
        $enabled = MoneySettings::flag($companyId, 'leave_payout_enabled');
        $monthDays = MoneySettings::number($companyId, 'leave_payout_month_days') ?: 30.0;
        $amount = $enabled ? round($days * $basic / $monthDays, 2) : 0.0;

        return ['days' => $days, 'raw_days' => $raw, 'clamped' => $raw < 0, 'entitlement_base' => $base, 'amount' => $amount, 'enabled' => $enabled, 'month_days' => $monthDays];
    }

    /**
     * Damaged / missing items of the clearance form. An item with a typed value becomes a charge line; one without a value is listed so HR types the charge.
     * @return array{priced: array<int, array{label: string, amount: float}>, unpriced: array<int, array{label: string, status: string}>}
     */
    private function clearanceCharges(int $companyId, HrExitCase $case): array
    {
        $out = ['priced' => [], 'unpriced' => []];
        $form = $case->clearance_form_request_id ? HrFormRequest::forCompany($companyId)->find($case->clearance_form_request_id) : null;
        $version = $form ? HrFormTemplateVersion::forCompany($companyId)->find($form->template_version_id) : null;
        if (!$form || !$version) {
            return $out;
        }
        foreach (FormSchema::sections($version->schema) as $section) {
            if (($section['type'] ?? '') !== 'checklist') {
                continue;
            }
            $labels = collect($section['items'] ?? [])->mapWithKeys(fn ($i) => [$i['key'] => $i['label_en'] ?? $i['key']]);
            foreach ($form->data[$section['key']]['items'] ?? [] as $key => $entry) {
                $status = $entry['status'] ?? null;
                if (!in_array($status, ['damaged', 'missing'], true)) {
                    continue;
                }
                $label = ucfirst($status) . ': ' . ($labels[$key] ?? $key) . ' (' . ($section['title_en'] ?? $section['key']) . ')';
                $value = isset($entry['value']) && is_numeric($entry['value']) ? round((float) $entry['value'], 2) : 0.0;
                if ($value > 0) {
                    $out['priced'][] = ['label' => $label, 'amount' => min($value, self::MAX_AMOUNT)];
                } else {
                    $out['unpriced'][] = ['label' => $label, 'status' => $status];
                }
            }
        }

        return $out;
    }

    // ------------------------------------------------------------ totals

    /** Totals and net from the lines. Never takes a number from the caller. */
    public function recompute(HrSettlement $settlement): HrSettlement
    {
        $sum = HrSettlementLine::forCompany((int) $settlement->created_by)->where('settlement_id', $settlement->id)
            ->selectRaw('kind, sum(amount) as total')->groupBy('kind')->pluck('total', 'kind');
        $get = fn (string $kind) => round((float) ($sum[$kind] ?? 0), 2);
        $net = round($get('leave') + $get('eos') + $get('ticket') + $get('addition') - $get('loan') - $get('charge') - $get('deduction'), 2);
        $settlement->forceFill([
            'salary_amount' => $get('salary'), 'leave_amount' => $get('leave'), 'eos_amount' => $get('eos'), 'ticket_amount' => $get('ticket'),
            'additions_total' => $get('addition'), 'loan_balance' => $get('loan'), 'charges_total' => $get('charge'), 'deductions_total' => $get('deduction'),
            'net_amount' => $net,
        ])->save();

        return $settlement;
    }

    // ------------------------------------------------------------ manual lines and EOS override

    /** @param array $input kind (ticket|addition|charge|deduction), label, amount, notes? */
    public function addLine(int $companyId, User $actor, HrSettlement $settlement, array $input): HrSettlementLine
    {
        return DB::transaction(function () use ($companyId, $actor, $settlement, $input) {
            $settlement = $this->lockEditable($companyId, $settlement->id);
            $data = $this->validatedLine($input, true);
            $line = HrSettlementLine::createForCompany($companyId, [
                'settlement_id' => $settlement->id, 'kind' => $data['kind'], 'label' => $data['label'], 'amount' => $data['amount'],
                'direction' => self::directionOf($data['kind']), 'post_to_payroll' => true, 'is_manual' => true, 'notes' => $data['notes'] ?? null,
                'sort' => 100 + (int) HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->where('is_manual', true)->count(),
            ], $actor->id);
            $this->recompute($settlement);
            $this->touched($settlement, 'settlement_line_added', $actor, $line->label . ' ' . number_format((float) $line->amount, 2, '.', ''));

            return $line;
        });
    }

    public function updateLine(int $companyId, User $actor, HrSettlement $settlement, int $lineId, array $input): HrSettlementLine
    {
        return DB::transaction(function () use ($companyId, $actor, $settlement, $lineId, $input) {
            $settlement = $this->lockEditable($companyId, $settlement->id);
            $line = $this->manualLine($companyId, $settlement, $lineId);
            $data = $this->validatedLine($input + ['kind' => $line->kind], false);
            $line->forceFill(['label' => $data['label'], 'amount' => $data['amount'], 'notes' => $data['notes'] ?? null])->save();
            $this->recompute($settlement);
            $this->touched($settlement, 'settlement_line_updated', $actor, $line->label);

            return $line;
        });
    }

    public function removeLine(int $companyId, User $actor, HrSettlement $settlement, int $lineId): void
    {
        DB::transaction(function () use ($companyId, $actor, $settlement, $lineId) {
            $settlement = $this->lockEditable($companyId, $settlement->id);
            $line = $this->manualLine($companyId, $settlement, $lineId);
            $label = $line->label;
            $line->delete();
            $this->recompute($settlement);
            $this->touched($settlement, 'settlement_line_removed', $actor, $label);
        });
    }

    private function manualLine(int $companyId, HrSettlement $settlement, int $lineId): HrSettlementLine
    {
        $line = HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->lockForUpdate()->findOrFail($lineId);
        if (!$line->is_manual) {
            throw ValidationException::withMessages(['line' => __('Calculated lines cannot be changed. Recalculate, or add a manual line.')]);
        }

        return $line;
    }

    private function validatedLine(array $input, bool $withKind): array
    {
        $rules = [
            'label' => ['required', 'string', 'max:190'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:' . self::MAX_AMOUNT],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
        if ($withKind) {
            $rules['kind'] = ['required', 'in:' . implode(',', HrSettlementLine::MANUAL_KINDS)];
        }
        $data = Validator::make($input, $rules)->validate();
        $data['label'] = trim($data['label']);
        if ($data['label'] === '') {
            throw ValidationException::withMessages(['label' => __('A label is required.')]);
        }
        $data['amount'] = round((float) $data['amount'], 2);

        return $data;
    }

    /** Sets (or clears, with null) the end-of-service amount HR decided. A reason is required. The caller checked override-hra-settlement-eos. */
    public function overrideEos(int $companyId, User $actor, HrSettlement $settlement, ?float $amount, ?string $reason): HrSettlement
    {
        return DB::transaction(function () use ($companyId, $actor, $settlement, $amount, $reason) {
            $settlement = $this->lockEditable($companyId, $settlement->id);
            $reason = $reason !== null ? trim($reason) : null;
            if ($amount !== null) {
                if ($amount < 0 || $amount > self::MAX_AMOUNT) {
                    throw ValidationException::withMessages(['amount' => __('Enter a valid amount.')]);
                }
                if ($reason === null || $reason === '') {
                    throw ValidationException::withMessages(['reason' => __('A reason is required to change the end-of-service amount.')]);
                }
            }
            $before = $settlement->eos_override_amount;
            $settlement->forceFill([
                'eos_override_amount' => $amount !== null ? round($amount, 2) : null, 'eos_override_reason' => $amount !== null ? mb_substr($reason, 0, 2000) : null,
                'eos_override_by' => $amount !== null ? $actor->id : null,
            ])->save();
            // The EOS line follows the override (the calculated amount stays in the snapshot).
            $computed = (float) ($settlement->calc_snapshot['eos']['amount'] ?? 0);
            $effective = $amount !== null ? round($amount, 2) : $computed;
            $line = HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->where('kind', 'eos')->first();
            if ($effective > 0) {
                $label = $amount !== null ? __('End of service (amount set by HR)') : __('End of service');
                $line ? $line->forceFill(['amount' => $effective, 'label' => $label])->save()
                    : HrSettlementLine::createForCompany($companyId, [
                        'settlement_id' => $settlement->id, 'kind' => 'eos', 'label' => $label, 'amount' => $effective, 'direction' => 'payment',
                        'post_to_payroll' => true, 'is_manual' => false, 'sort' => 20,
                    ], $actor->id);
            } elseif ($line) {
                $line->delete();
            }
            $snapshot = $settlement->calc_snapshot ?? [];
            $snapshot['eos']['override'] = $amount !== null ? round($amount, 2) : null;
            $snapshot['eos']['effective'] = $effective;
            $settlement->forceFill(['calc_snapshot' => $snapshot])->save();
            $this->recompute($settlement);
            AuditLogger::record('hra_settlement', (int) $settlement->id, $companyId, (int) $settlement->employee_id, [
                'eos_override_amount' => [$before, $amount !== null ? round($amount, 2) : null],
                'eos_override_reason' => [null, $amount !== null ? mb_substr((string) $reason, 0, 500) : 'override cleared'],
            ], ['eos_override_amount']);
            $this->touched($settlement, $amount !== null ? 'settlement_eos_override' : 'settlement_eos_override_cleared', $actor, $reason, ['amount' => $amount]);

            return $settlement->fresh('lines');
        });
    }

    private function lockEditable(int $companyId, int $id): HrSettlement
    {
        $settlement = HrSettlement::forCompany($companyId)->lockForUpdate()->findOrFail($id);
        if (!$settlement->isEditable()) {
            throw ValidationException::withMessages(['status' => __('This settlement is locked.')]);
        }

        return $settlement;
    }

    private function touched(HrSettlement $settlement, string $action, User $actor, ?string $note = null, array $meta = []): void
    {
        $case = HrExitCase::forCompany((int) $settlement->created_by)->find($settlement->exit_case_id);
        if ($case) {
            ExitEventLogger::log($case, $action, $actor, $note, $meta + ['settlement_id' => $settlement->id]);
        }
    }

    // ------------------------------------------------------------ approval

    /**
     * @param string|null $overrideReason needed (with override-hra-exit-close) to submit before the clearance form is approved
     */
    public function submit(int $companyId, User $actor, HrSettlement $settlement, ?string $overrideReason = null): HrSettlement
    {
        return DB::transaction(function () use ($companyId, $actor, $settlement, $overrideReason) {
            $settlement = HrSettlement::forCompany($companyId)->lockForUpdate()->findOrFail($settlement->id);
            if (!$settlement->isEditable() || $settlement->calculated_at === null) {
                throw ValidationException::withMessages(['status' => $settlement->isEditable() ? __('Calculate the settlement first.') : __('This settlement is locked.')]);
            }
            $case = HrExitCase::forCompany($companyId)->lockForUpdate()->findOrFail($settlement->exit_case_id);
            if (!in_array($case->status, ['clearance', 'settlement'], true)) {
                throw ValidationException::withMessages(['status' => __('The exit case is not open.')]);
            }
            // The clearance form must have its final approval (case status settlement) unless a user with the override permission says why not.
            $overrideReason = $overrideReason !== null ? trim($overrideReason) : '';
            if ($case->status !== 'settlement') {
                if (!$actor->can('override-hra-exit-close')) {
                    throw ValidationException::withMessages(['status' => __('The exit clearance form must be approved before the settlement is submitted.')]);
                }
                if ($overrideReason === '') {
                    throw ValidationException::withMessages(['override_reason' => __('The exit clearance form is not approved yet. Write why the settlement is submitted anyway.')]);
                }
            }
            $this->recompute($settlement);
            $this->assertLoanLinesCurrent($companyId, $settlement);
            if ($case->status !== 'settlement') {
                ExitEventLogger::log($case, 'settlement_submitted_before_clearance', $actor, mb_substr($overrideReason, 0, 2000), ['settlement_id' => $settlement->id]);
            }
            $context = ['amount' => abs((float) $settlement->net_amount)];
            if ($settlement->approval_request_id) {
                $this->engine->resubmit($companyId, $actor, (int) $settlement->approval_request_id, $context);
                $approvalId = (int) $settlement->approval_request_id;
            } else {
                $approvalId = $this->engine->start($companyId, self::CHAIN, HrSettlement::SUBJECT, $settlement->id, (int) $settlement->employee_id, $actor, $context)->id;
            }
            // When every step was skipped by its condition the engine approved (and posted) the settlement already: keep that status.
            $settlement->refresh();
            $update = ['approval_request_id' => $approvalId, 'submitted_at' => now()];
            if ($settlement->status === 'calculated') {
                $update['status'] = 'in_approval';
            }
            $settlement->forceFill($update)->save();
            ExitEventLogger::log($case, 'settlement_submitted', $actor, null, ['settlement_id' => $settlement->id]);

            return $settlement->fresh('lines');
        });
    }

    /**
     * A loan line is a copy of the balance at calculation time. Locks every loan it names and refuses the settlement when a loan is no longer
     * open (written off, paid, cancelled, already in another settlement) or its balance moved, or when an open loan has no line. No deduction is
     * ever created for a loan that is not open.
     */
    private function assertLoanLinesCurrent(int $companyId, HrSettlement $settlement): void
    {
        $lines = HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->where('kind', 'loan')->get();
        // Reconciles the loans with payroll first (an instalment payroll just deducted lowers the balance).
        $open = $this->money->openLoans($companyId, (int) $settlement->employee_id)->keyBy(fn ($loan) => (int) $loan->id);
        $stale = ValidationException::withMessages(['loan' => __('The loan balance changed since the settlement was calculated. Recalculate the settlement.')]);
        // Lock the real loan rows (the latest committed state, not the snapshot of this transaction) before judging them.
        $ids = $lines->pluck('source_id')->filter()->map(fn ($id) => (int) $id)->all();
        $locked = $ids ? HrLoan::forCompany($companyId)->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id') : collect();
        $seen = [];
        foreach ($lines as $line) {
            $id = (int) $line->source_id;
            $current = $open->get($id);
            if ($line->source_type !== 'loan' || !$id || !$current || abs((float) $current->balance - (float) $line->amount) > 0.004) {
                throw $stale;
            }
            $row = $locked->get($id);
            if ($row && (!$row->isOpen() || (int) $row->employee_id !== (int) $settlement->employee_id || abs((float) $row->balance - (float) $line->amount) > 0.004)) {
                throw $stale;
            }
            $seen[] = $id;
        }
        if ($open->keys()->diff($seen)->isNotEmpty()) {
            throw $stale;
        }
    }

    // ------------------------------------------------------------ posting

    /**
     * Final approval -> posted. Runs inside the approval transaction (a failure rolls the approval back, except the PDF and the document
     * which are best effort). Idempotent: a posted settlement is returned untouched.
     */
    public function post(HrSettlement $settlement, User $actor): HrSettlement
    {
        $companyId = (int) $settlement->created_by;

        return DB::transaction(function () use ($companyId, $settlement, $actor) {
            $settlement = HrSettlement::forCompany($companyId)->lockForUpdate()->findOrFail($settlement->id);
            if ($settlement->status === 'posted') {
                return $settlement;
            }
            if ($settlement->status !== 'approved') {
                throw ValidationException::withMessages(['status' => __('Only an approved settlement can be posted.')]);
            }
            $this->recompute($settlement);
            $this->assertLoanLinesCurrent($companyId, $settlement);
            $payDate = max($settlement->as_of_date->toDateString(), now()->toDateString());

            foreach (HrSettlementLine::forCompany($companyId)->where('settlement_id', $settlement->id)->orderBy('sort')->orderBy('id')->get() as $line) {
                if ($line->post_to_payroll && (float) $line->amount > 0) {
                    $exists = HrPayrollItem::forCompany($companyId)->where('source_type', 'settlement_line')->where('source_id', $line->id)->where('status', '!=', 'cancelled')->exists();
                    if (!$exists) {
                        HrPayrollItem::createForCompany($companyId, [
                            'employee_id' => $settlement->employee_id, 'leave_application_id' => null,
                            'kind' => $line->direction === 'payment' ? 'settlement_payment' : 'settlement_deduction',
                            'quantity' => 1, 'amount' => $line->amount, 'label' => mb_substr($line->label, 0, 120),
                            'source_type' => 'settlement_line', 'source_id' => $line->id, 'period_date' => $payDate, 'status' => 'pending',
                            'notes' => 'Final settlement ' . self::numberOf($settlement),
                        ], $actor->id);
                    }
                }
                if ($line->kind === 'loan' && $line->source_type === 'loan' && $line->source_id) {
                    $loan = $this->money->openLoans($companyId, (int) $settlement->employee_id)->firstWhere('id', (int) $line->source_id);
                    $loan && $this->money->markMoved($loan, $settlement->id, $actor);
                }
            }
            $settlement->forceFill(['status' => 'posted', 'posted_at' => now(), 'posted_by' => $actor->id])->save();
            AuditLogger::record('hra_settlement', (int) $settlement->id, $companyId, (int) $settlement->employee_id, [
                'status' => ['approved', 'posted'], 'net_amount' => [null, (float) $settlement->net_amount],
            ], ['net_amount']);
            $case = HrExitCase::forCompany($companyId)->find($settlement->exit_case_id);
            if ($case) {
                ExitEventLogger::log($case, 'settlement_posted', $actor, null, ['settlement_id' => $settlement->id, 'net' => (float) $settlement->net_amount]);
            }

            // The filed copy is best effort: a PDF problem must not undo the approval and the payroll items. HR can download it on demand.
            try {
                $this->file($settlement->fresh(), $actor);
            } catch (\Throwable $e) {
                report($e);
            }

            return $settlement->fresh('lines');
        });
    }

    /** Writes the unmasked PDF to the private disk and files it as the employee's `final_settlement` document. */
    public function file(HrSettlement $settlement, User $actor): void
    {
        $companyId = (int) $settlement->created_by;
        $bytes = app(SettlementPdfService::class)->render($settlement, false);
        $number = self::numberOf($settlement);
        $path = 'hr-advanced/' . $companyId . '/exits/' . $settlement->exit_case_id . '/final-settlement-' . $number . '.pdf';
        app(\Workdo\HrAdvanced\Services\Documents\ScanVault::class)->put($path, $bytes);
        $settlement->forceFill(['final_pdf_path' => $path])->save();

        $type = HrDocumentType::forCompany($companyId)->where('code', 'final_settlement')->first()
            ?? HrDocumentType::createForCompany($companyId, [
                'code' => 'final_settlement', 'name_en' => 'Final settlement', 'name_ar' => 'المخالصة النهائية', 'requires_number' => false,
                'is_core' => false, 'alert_days' => [], 'is_active' => true,
            ]);
        $already = HrDocument::forCompany($companyId)->where('employee_id', $settlement->employee_id)->where('document_type_id', $type->id)->where('file_path', $path)->exists();
        if ($already) {
            return;
        }
        $version = (int) HrDocument::forCompany($companyId)->where('employee_id', $settlement->employee_id)->where('document_type_id', $type->id)->max('version');
        HrDocument::forCompany($companyId)->where('employee_id', $settlement->employee_id)->where('document_type_id', $type->id)->where('is_current', true)->update(['is_current' => false]);
        HrDocument::createForCompany($companyId, [
            'employee_id' => $settlement->employee_id, 'document_type_id' => $type->id, 'number' => $number, 'issue_date' => now()->toDateString(),
            'expiry_date' => null, 'file_path' => $path, 'original_name' => 'final-settlement-' . $number . '.pdf', 'version' => $version + 1, 'is_current' => true,
        ], $actor->id);
    }

    // ------------------------------------------------------------ read model

    /**
     * The settlement summary page data. $mask hides every money figure (viewer without view-hra-sensitive-data): the numbers become null.
     * @return array<string,mixed>
     */
    public function present(HrSettlement $settlement, bool $mask): array
    {
        $money = fn ($v) => $mask || $v === null ? null : round((float) $v, 2);
        $snapshot = $settlement->calc_snapshot ?? [];

        return [
            'id' => $settlement->id, 'number' => self::numberOf($settlement), 'exit_case_id' => $settlement->exit_case_id, 'employee_id' => $settlement->employee_id,
            'status' => $settlement->status, 'as_of_date' => $settlement->as_of_date?->toDateString(), 'masked' => $mask,
            'years_of_service' => $mask ? null : (float) $settlement->years_of_service, 'unpaid_days' => $mask ? null : (float) $settlement->unpaid_days,
            'leave_balance_days' => $mask ? null : (float) $settlement->leave_balance_days,
            'basic_salary' => $money($settlement->basic_salary), 'salary_amount' => $money($settlement->salary_amount), 'leave_amount' => $money($settlement->leave_amount),
            'eos_amount' => $money($settlement->eos_amount), 'eos_override_amount' => $money($settlement->eos_override_amount),
            'eos_override_reason' => $mask ? null : $settlement->eos_override_reason, 'eos_is_overridden' => $settlement->eos_override_amount !== null,
            'ticket_amount' => $money($settlement->ticket_amount), 'additions_total' => $money($settlement->additions_total), 'loan_balance' => $money($settlement->loan_balance),
            'charges_total' => $money($settlement->charges_total), 'deductions_total' => $money($settlement->deductions_total), 'net_amount' => $money($settlement->net_amount),
            'employee_owes' => !$mask && (float) $settlement->net_amount < 0,
            'calculated_at' => $settlement->calculated_at?->format('Y-m-d H:i'), 'submitted_at' => $settlement->submitted_at?->format('Y-m-d H:i'),
            'approved_at' => $settlement->approved_at?->format('Y-m-d H:i'), 'posted_at' => $settlement->posted_at?->format('Y-m-d H:i'),
            'has_pdf' => (bool) $settlement->final_pdf_path, 'approval_request_id' => $settlement->approval_request_id,
            'lines' => $settlement->lines()->get()->map(fn (HrSettlementLine $l) => [
                'id' => $l->id, 'kind' => $l->kind, 'label' => $l->label, 'direction' => $l->direction, 'amount' => $money($l->amount),
                'post_to_payroll' => (bool) $l->post_to_payroll, 'is_manual' => (bool) $l->is_manual, 'notes' => $mask ? null : $l->notes,
            ])->values()->all(),
            'unpriced_items' => $snapshot['unpriced_clearance_items'] ?? [],
            'notes' => [
                'leave_clamped' => (bool) ($snapshot['leave']['clamped'] ?? false), 'eos_eligible' => $snapshot['eos']['eligible'] ?? null,
                'eos_days_per_year' => $snapshot['eos']['days_per_year'] ?? null,
            ],
        ];
    }
}
