<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use App\Support\ProvisionalFeatures;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Workdo\DoubleEntry\Models\PeriodSchedule;
use Workdo\DoubleEntry\Services\PeriodSchedules;

/**
 * Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules.
 * Preview only: there is no action that posts a journal.
 */
class PeriodScheduleController extends Controller
{
    public function __construct(private PeriodSchedules $schedules)
    {
    }

    public function index(Request $request)
    {
        $this->authorizeManage();
        $company = creatorId();
        $lookup = null;
        if ($request->filled('lookup_type') && $request->filled('lookup_number') && isset(PeriodSchedule::SOURCES[$request->string('lookup_type')->toString()])) {
            $type = $request->string('lookup_type')->toString();
            $lookup = ['type' => $type, 'number' => $request->string('lookup_number')->toString(),
                'lines' => $this->schedules->documentLines($company, PeriodSchedule::SOURCES[$type], $request->string('lookup_number')->toString())];
        }
        $list = PeriodSchedule::where('created_by', $company)->orderByDesc('id')->get();

        return Inertia::render('DoubleEntry/PeriodSchedules/Index', [
            'enabled' => PeriodSchedules::enabled($company),
            'schedules' => $list->map(fn (PeriodSchedule $s) => $this->row($s, $list))->values(),
            'accounts' => array_values(array_filter($this->schedules->accounts($company), fn ($a) => $a['active'])),
            'types' => collect(PeriodSchedule::TYPES)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label), 'categories' => PeriodSchedules::ACCOUNT_CATEGORIES[$key]])->values(),
            'methods' => collect(PeriodSchedule::METHODS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'lookup' => $lookup,
        ]);
    }

    public function show(PeriodSchedule $schedule)
    {
        $this->authorizeManage();
        $this->own($schedule);
        $company = creatorId();

        return Inertia::render('DoubleEntry/PeriodSchedules/Show', [
            'enabled' => PeriodSchedules::enabled($company),
            'schedule' => $schedule->toArray() + [
                'type_label' => __(PeriodSchedule::TYPES[$schedule->type]),
                'method_label' => __(PeriodSchedule::METHODS[$schedule->method] ?? $schedule->method),
                'balance_account' => $this->schedules->accountLabel($company, $schedule->balance_account_id),
                'pl_account' => $this->schedules->accountLabel($company, $schedule->pl_account_id),
            ],
            'detail' => $this->schedules->detail($schedule),
            'accounts' => array_values(array_filter($this->schedules->accounts($company), fn ($a) => $a['active'])),
            'methods' => collect(PeriodSchedule::METHODS)->map(fn ($label, $key) => ['value' => $key, 'label' => __($label)])->values(),
            'categories' => PeriodSchedules::ACCOUNT_CATEGORIES[$schedule->type],
            // Finance phase 2 D2c (provisional): posting.
            'posting' => [
                'enabled' => \Workdo\DoubleEntry\Services\PeriodSchedulePosting::enabled($company),
                'can_post' => Auth::user()->can(\Workdo\DoubleEntry\Services\PeriodSchedulePosting::PERMISSION),
                'postings' => app(\Workdo\DoubleEntry\Services\PeriodSchedulePosting::class)->postings($schedule),
            ],
        ]);
    }

    public function toggle(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = creatorId();
        $old = PeriodSchedules::enabled($company);
        DB::transaction(function () use ($data, $company, $old) {
            setSetting(PeriodSchedules::ENABLED, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, 'Accrual and deferral schedules', 'changed', [PeriodSchedules::ENABLED => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? __('Schedules are switched on.') : __('Schedules are switched off.'));
    }

    public function store(Request $request)
    {
        $this->authorizeManage(true);
        $company = creatorId();
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(PeriodSchedule::TYPES))],
            'source_line_id' => 'required|integer',
        ] + $this->rules());
        $source = $this->schedules->sourceLine($company, PeriodSchedule::SOURCES[$data['type']], (int) $data['source_line_id']);
        if (!$source) {
            throw ValidationException::withMessages(['source_line_id' => __('The selected source line is not available.')]);
        }
        $this->checkValues($data, $data['type'], $source['amount']);

        $schedule = DB::transaction(function () use ($data, $company, $source) {
            $year = substr($data['start_date'], 0, 4);
            $last = PeriodSchedule::where('created_by', $company)->where('number', 'like', "PS-{$year}-%")->lockForUpdate()->pluck('number')
                ->map(fn ($n) => (int) substr($n, 8))->max() ?? 0;

            return app(AuditTrail::class)->created(fn () => PeriodSchedule::create([
                'number' => sprintf('PS-%s-%03d', $year, $last + 1),
                'type' => $data['type'],
                'source_type' => PeriodSchedule::SOURCES[$data['type']],
                'source_id' => $source['document_id'],
                'source_line_id' => $source['line_id'],
                'source_amount' => $source['amount'],
                'creator_id' => Auth::id(),
                'created_by' => $company,
                'status' => 'active',
            ] + $this->values($data)));
        });

        return redirect()->route('double-entry.period-schedules.show', $schedule->id)->with('success', __('Schedule :number saved. Nothing is posted.', ['number' => $schedule->number]));
    }

    public function update(Request $request, PeriodSchedule $schedule)
    {
        $this->authorizeManage(true);
        $this->own($schedule);
        if ($schedule->status !== 'active') {
            throw ValidationException::withMessages(['schedule' => __('A cancelled schedule cannot be changed.')]);
        }
        if ($schedule->activated_at) {
            throw ValidationException::withMessages(['schedule' => __('This schedule is active for posting. It can no longer be changed.')]);
        }
        $data = $request->validate($this->rules() + ['refresh_source' => 'nullable|boolean']);
        $source = $this->schedules->sourceLine((int) $schedule->created_by, $schedule->source_type, (int) $schedule->source_line_id);
        $this->checkValues($data, $schedule->type, $source['amount'] ?? null);
        $values = $this->values($data);
        if (!empty($data['refresh_source']) && $source) {
            // The user has seen the source change and accepts its new amount.
            $values['source_amount'] = $source['amount'];
        }
        app(AuditTrail::class)->record($schedule, 'changed', fn () => $schedule->update($values));

        return back()->with('success', __('Schedule saved. Nothing is posted.'));
    }

    public function cancel(Request $request, PeriodSchedule $schedule)
    {
        $this->authorizeManage(true);
        $this->own($schedule);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        if ($schedule->status !== 'active') {
            throw ValidationException::withMessages(['schedule' => __('This schedule is already cancelled.')]);
        }
        if ($schedule->activated_at && !$schedule->settled_at) {
            throw ValidationException::withMessages(['schedule' => __('Settle the schedule before cancelling it.')]);
        }
        app(AuditTrail::class)->record($schedule, 'cancelled', fn () => $schedule->update(['status' => 'cancelled', 'cancel_reason' => $data['reason'], 'cancelled_at' => now()]));

        return back()->with('success', __('Schedule cancelled. It stays in the list for the record.'));
    }

    public function activate(PeriodSchedule $schedule, \Workdo\DoubleEntry\Services\PeriodSchedulePosting $posting)
    {
        try {
            $posting->activate($schedule);
        } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Schedule activated for posting.'));
    }

    public function run(Request $request, \Workdo\DoubleEntry\Services\PeriodSchedulePosting $posting)
    {
        $data = $request->validate(['month' => 'required|date_format:Y-m']);
        try {
            $count = $posting->run((int) creatorId(), $data['month']);
        } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __(':count recognition journal(s) posted.', ['count' => $count]));
    }

    public function settle(Request $request, PeriodSchedule $schedule, \Workdo\DoubleEntry\Services\PeriodSchedulePosting $posting)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        try {
            $rest = $posting->settle($schedule, $data['reason']);
        } catch (\Workdo\Account\Exceptions\PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Schedule settled: :amount posted.', ['amount' => number_format($rest, 2)]));
    }

    private function rules(): array
    {
        return [
            'amount' => 'required|numeric|gt:0|max:9999999999999',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'method' => ['required', Rule::in(array_keys(PeriodSchedule::METHODS))],
            'balance_account_id' => 'nullable|integer',
            'pl_account_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:500',
        ];
    }

    /** Accounts may be left empty (the schedule is flagged), but a chosen one must be the company's and of the right kind. */
    private function checkValues(array $data, string $type, ?float $sourceAmount): void
    {
        $company = creatorId();
        $accounts = $this->schedules->accounts($company);
        [$balanceCategory, $plCategory] = PeriodSchedules::ACCOUNT_CATEGORIES[$type];
        $errors = [];
        foreach (['balance_account_id' => $balanceCategory, 'pl_account_id' => $plCategory] as $field => $category) {
            if (empty($data[$field])) {
                continue;
            }
            $account = $accounts[(int) $data[$field]] ?? null;
            if (!$account || !$account['active']) {
                $errors[$field] = __('The selected account is not available.');
            } elseif ($account['category'] !== $category) {
                $errors[$field] = __('Choose an account of the kind :kind.', ['kind' => __(ucfirst($category))]);
            }
        }
        if ($sourceAmount !== null && round((float) $data['amount'], 2) - $sourceAmount >= 0.005) {
            $errors['amount'] = __('The amount cannot be more than the source line (:amount).', ['amount' => number_format($sourceAmount, 2)]);
        }
        $s = \Carbon\CarbonImmutable::parse($data['start_date']);
        $e = \Carbon\CarbonImmutable::parse($data['end_date']);
        $months = ($e->year - $s->year) * 12 + $e->month - $s->month + 1;
        if ($months > 120) {
            $errors['end_date'] = __('A schedule can cover at most 120 months.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function values(array $data): array
    {
        return [
            'amount' => round((float) $data['amount'], 2),
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'method' => $data['method'],
            'balance_account_id' => $data['balance_account_id'] ?? null,
            'pl_account_id' => $data['pl_account_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function row(PeriodSchedule $s, $all): array
    {
        $company = (int) $s->created_by;
        $source = $this->schedules->sourceLine($company, $s->source_type, (int) $s->source_line_id);
        $periods = $this->schedules->periods((float) $s->amount, $s->start_date->toDateString(), $s->end_date->toDateString(), $s->method);

        return [
            'id' => $s->id, 'number' => $s->number, 'type' => __(PeriodSchedule::TYPES[$s->type]), 'status' => $s->status,
            'source' => $source['number'] ?? null, 'source_url' => $source ? $this->schedules->sourceUrl($s->source_type, $source['document_id']) : null,
            'amount' => (float) $s->amount, 'start_date' => $s->start_date->toDateString(), 'end_date' => $s->end_date->toDateString(),
            'months' => count($periods),
            'flags' => collect($this->schedules->flags($s, $source, $periods, $all))->pluck(1)->unique()->values(),
        ];
    }

    private function own(PeriodSchedule $schedule): void
    {
        abort_unless((int) $schedule->created_by === (int) creatorId(), 404);
    }

    /** Changes also need the switch on, so nothing is edited by accident while the feature is off. */
    private function authorizeManage(bool $change = false): void
    {
        abort_unless(Auth::user()->can('manage-period-schedules'), 403);
        if ($change && !PeriodSchedules::enabled()) {
            abort(403, __('Accrual and deferral schedules are switched off for this company.'));
        }
    }
}

