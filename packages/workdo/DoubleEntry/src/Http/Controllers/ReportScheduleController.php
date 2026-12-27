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
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Models\ReportScheduleDelivery;
use Workdo\DoubleEntry\Services\CashFlowForecast;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\DoubleEntry\Services\ReportSchedules;
use Workdo\DoubleEntry\Services\ScheduledReportSender;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch and scheduled report emails. Sending (G1) is
 * done by the command finance:send-report-schedules; the only send from this page is a test email to the person
 * who clicks. Scheduled emails need their switch on and the finance email server lock open.
 */
class ReportScheduleController extends Controller
{
    public function __construct(private ReportSchedules $schedules)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->can('manage-cash-forecast') || $user->can('manage-report-schedules') || $user->can('manage-cash-forecast-assumptions'), 403);
        $company = (int) creatorId();
        $today = now()->toDateString();
        $canSchedules = $user->can('manage-report-schedules');
        $preview = null;
        if ($canSchedules && $request->filled('preview')) {
            $schedule = ReportSchedule::where('created_by', $company)->find((int) $request->query('preview'));
            abort_unless($schedule, 404);
            $runDate = $request->date('run_date')?->toDateString() ?? $this->schedules->nextDue($schedule, $today);
            $preview = ['id' => $schedule->id] + $this->schedules->preview($schedule, $runDate);
        }

        return Inertia::render('DoubleEntry/ReportSchedules/Index', [
            'forecastEnabled' => CashFlowForecast::enabled($company),
            'schedulesEnabled' => ReportSchedules::enabled($company),
            'canForecast' => $user->can('manage-cash-forecast'),
            'canSchedules' => $canSchedules,
            'canAssumptions' => $user->can('manage-cash-forecast-assumptions'),
            'assumptions' => $user->can('manage-cash-forecast-assumptions') && \Illuminate\Support\Facades\Schema::hasTable('cash_forecast_assumptions')
                ? DB::table('cash_forecast_assumptions')->where('company_id', $company)->where('expected_date', '>=', now()->subMonths(3)->toDateString())
                    ->orderBy('expected_date')->get(['id', 'expected_date', 'direction', 'amount', 'label', 'notes'])->map(fn ($a) => (array) $a + ['amount' => (float) $a->amount])->values()
                : [],
            'schedules' => $canSchedules ? ReportSchedule::where('created_by', $company)->orderBy('name')->get()->map(fn (ReportSchedule $s) => $s->only(['id', 'name', 'report', 'period', 'frequency', 'run_day', 'recipient_ids', 'is_active'])
                + ['next_due' => $this->schedules->nextDue($s, $today), 'deliverable' => count($this->schedules->deliverable($s))])->values() : [],
            'reports' => collect(FinanceReportRegistry::definitions())->filter(fn ($d, $key) => ReportSchedules::schedulable($key))->map(fn ($d, $key) => ['key' => $key, 'title' => $d['title']])->values(),
            'emailLocked' => !ProvisionalFeatures::emailAllowed(),
            'deliveries' => $canSchedules ? ReportScheduleDelivery::where('created_by', $company)->with('schedule:id,name')->latest('id')->limit(20)->get()
                ->map(fn (ReportScheduleDelivery $d) => ['id' => $d->id, 'schedule' => $d->schedule?->name, 'due_date' => $d->due_date->toDateString(),
                    'recipient' => \App\Models\User::where('id', $d->recipient_id)->value('name'), 'status' => $d->status, 'reason' => $d->reason,
                    'attempts' => (int) $d->attempts, 'sent_at' => $d->sent_at?->toDateTimeString()])->values() : [],
            'users' => $canSchedules ? $this->schedules->users($company) : [],
            'periods' => collect(ReportSchedule::PERIODS)->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values(),
            'frequencies' => collect(ReportSchedule::FREQUENCIES)->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values(),
            'preview' => $preview,
        ]);
    }

    public function toggleForecast(Request $request)
    {
        abort_unless(Auth::user()->can('manage-cash-forecast'), 403);

        return $this->toggle($request, CashFlowForecast::ENABLED, CashFlowForecast::enabled(), 'Cash-flow forecast',
            __('The cash-flow forecast is switched on.'), __('The cash-flow forecast is switched off.'));
    }

    public function toggleSchedules(Request $request)
    {
        abort_unless(Auth::user()->can('manage-report-schedules'), 403);

        return $this->toggle($request, ReportSchedules::ENABLED, ReportSchedules::enabled(), 'Scheduled report emails',
            __('Scheduled report emails are switched on. Due reports are emailed from 06:00 (:zone), while the server cron runs.', ['zone' => config('provisional.email_timezone')]), __('Scheduled report emails are switched off.'), true);
    }

    /** Email this schedule's report, built with your own rights, to you only (whatever recipients are saved). */
    public function testSend(ReportSchedule $schedule, ScheduledReportSender $sender)
    {
        $this->authorizeSchedules();
        abort_unless((int) $schedule->created_by === (int) creatorId(), 404);
        $user = Auth::user();
        $reasons = array_values(array_filter($sender->refusals($schedule, (int) $user->id), fn ($r) => $r !== __('The schedule is switched off.')));
        if ($reasons) {
            return back()->with('error', implode(' ', $reasons));
        }
        $runDate = now((string) config('provisional.email_timezone', 'Asia/Qatar'))->toDateString();
        try {
            $sender->mail($schedule, $user, $runDate);
        } catch (\Throwable $exception) {
            report($exception);
            app(AuditTrail::class)->summary('report_schedule', (int) $schedule->created_by, (int) $schedule->id, $schedule->name, 'test_failed', ['to' => $user->email]);

            return back()->with('error', __('The test email could not be sent: :reason', ['reason' => \App\Support\MailErrorText::clean($exception->getMessage())]));
        }
        app(AuditTrail::class)->summary('report_schedule', (int) $schedule->created_by, (int) $schedule->id, $schedule->name, 'test_sent', ['to' => $user->email, 'run_date' => $runDate]);

        return back()->with('success', __('A test email was sent to :email.', ['email' => $user->email]));
    }

    public function store(Request $request)
    {
        $this->authorizeSchedules();
        $company = (int) creatorId();
        $values = $this->values($request, $company);
        app(AuditTrail::class)->created(fn () => ReportSchedule::create($values + ['is_active' => true, 'creator_id' => Auth::id(), 'created_by' => $company]));

        return back()->with('success', __('Schedule saved.'));
    }

    public function update(Request $request, ReportSchedule $schedule)
    {
        $this->authorizeSchedules();
        abort_unless((int) $schedule->created_by === (int) creatorId(), 404);
        $values = $this->values($request, (int) $schedule->created_by) + ['is_active' => $request->boolean('is_active', $schedule->is_active)];
        app(AuditTrail::class)->record($schedule, 'changed', fn () => $schedule->update($values));

        return back()->with('success', __('Schedule saved.'));
    }

    /** D3c: add a manual cash-forecast assumption (an estimate; nothing is posted). Needs the forecast switched on. */
    public function storeAssumption(Request $request)
    {
        $this->authorizeAssumptions();
        $data = $request->validate([
            'expected_date' => 'required|date',
            'direction' => 'required|in:in,out',
            'amount' => 'required|numeric|gt:0|max:9999999999999|decimal:0,2',
            'label' => 'required|string|max:191',
            'notes' => 'nullable|string|max:500',
        ]);
        $company = (int) creatorId();
        DB::transaction(function () use ($data, $company) {
            $id = DB::table('cash_forecast_assumptions')->insertGetId([
                'company_id' => $company, 'expected_date' => $data['expected_date'], 'direction' => $data['direction'], 'amount' => round((float) $data['amount'], 2),
                'label' => $data['label'], 'notes' => $data['notes'] ?? null, 'creator_id' => Auth::id(), 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(AuditTrail::class)->summary('cash_forecast_assumption', $company, $id, $data['label'], 'created', ['expected_date' => $data['expected_date'], 'direction' => $data['direction'], 'amount' => round((float) $data['amount'], 2)]);
        });

        return back()->with('success', __('Assumption added. Nothing is posted.'));
    }

    public function destroyAssumption(int $assumption)
    {
        $this->authorizeAssumptions();
        $company = (int) creatorId();
        $row = DB::table('cash_forecast_assumptions')->where('company_id', $company)->where('id', $assumption)->first();
        abort_unless($row, 404);
        DB::transaction(function () use ($row, $company) {
            DB::table('cash_forecast_assumptions')->where('id', $row->id)->delete();
            app(AuditTrail::class)->summary('cash_forecast_assumption', $company, (int) $row->id, $row->label, 'deleted', ['expected_date' => $row->expected_date, 'direction' => $row->direction, 'amount' => (float) $row->amount]);
        });

        return back()->with('success', __('Assumption removed.'));
    }

    private function authorizeAssumptions(): void
    {
        abort_unless(Auth::user()->can('manage-cash-forecast-assumptions'), 403);
        if (!CashFlowForecast::enabled()) {
            abort(403, __('The cash-flow forecast is switched off for this company.'));
        }
    }

    private function toggle(Request $request, string $key, bool $old, string $name, string $on, string $off, bool $email = false)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        $email ? ProvisionalFeatures::refuseEmailSwitchOn((bool) $data['enabled']) : ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
        $company = (int) creatorId();
        DB::transaction(function () use ($data, $company, $old, $key, $name) {
            setSetting($key, $data['enabled'] ? 'on' : 'off', $company);
            if ($old !== (bool) $data['enabled']) {
                app(AuditTrail::class)->summary('setting', $company, 0, $name, 'changed', [$key => $data['enabled'] ? 'on' : 'off']);
            }
        });

        return back()->with('success', $data['enabled'] ? $on : $off);
    }

    private function values(Request $request, int $company): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'report' => ['required', 'string', Rule::in(array_values(array_filter(array_keys(FinanceReportRegistry::definitions()), fn ($key) => ReportSchedules::schedulable($key))))],
            'period' => ['required', Rule::in(array_keys(ReportSchedule::PERIODS))],
            'frequency' => ['required', Rule::in(array_keys(ReportSchedule::FREQUENCIES))],
            'run_day' => 'nullable|integer|min:1|max:28',
            'recipient_ids' => 'required|array|min:1|max:50',
            'recipient_ids.*' => 'integer|distinct',
        ]);
        if ($data['frequency'] === 'weekly' && ($data['run_day'] ?? 1) > 7) {
            throw ValidationException::withMessages(['run_day' => __('For a weekly schedule choose a weekday from 1 (Monday) to 7 (Sunday).')]);
        }
        $allowed = array_column($this->schedules->users($company), 'id');
        foreach ($data['recipient_ids'] as $id) {
            if (!in_array((int) $id, $allowed, true)) {
                throw ValidationException::withMessages(['recipient_ids' => __('Choose active users of this company only.')]);
            }
        }

        return [
            'name' => $data['name'], 'report' => $data['report'], 'period' => $data['period'], 'frequency' => $data['frequency'],
            'run_day' => $data['frequency'] === 'daily' ? null : ($data['run_day'] ?? 1),
            'recipient_ids' => array_values(array_map('intval', $data['recipient_ids'])),
        ];
    }

    private function authorizeSchedules(): void
    {
        abort_unless(Auth::user()->can('manage-report-schedules'), 403);
        if (!ReportSchedules::enabled()) {
            abort(403, __('Scheduled report emails are switched off for this company.'));
        }
    }
}
