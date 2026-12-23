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
use Workdo\DoubleEntry\Services\CashFlowForecast;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\DoubleEntry\Services\ReportSchedules;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch and scheduled report emails. Configuration and
 * preview only: there is no action that sends mail, queues a job or registers a schedule.
 */
class ReportScheduleController extends Controller
{
    public function __construct(private ReportSchedules $schedules)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        abort_unless($user->can('manage-cash-forecast') || $user->can('manage-report-schedules'), 403);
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
            'schedules' => $canSchedules ? ReportSchedule::where('created_by', $company)->orderBy('name')->get()->map(fn (ReportSchedule $s) => $s->only(['id', 'name', 'report', 'period', 'frequency', 'run_day', 'recipient_ids', 'is_active'])
                + ['next_due' => $this->schedules->nextDue($s, $today), 'deliverable' => count($this->schedules->deliverable($s))])->values() : [],
            'reports' => collect(FinanceReportRegistry::definitions())->map(fn ($d, $key) => ['key' => $key, 'title' => $d['title']])->values(),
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
            __('Scheduled report emails are switched on (preview only, nothing is sent).'), __('Scheduled report emails are switched off.'));
    }

    public function store(Request $request)
    {
        $this->authorizeSchedules();
        $company = (int) creatorId();
        $values = $this->values($request, $company);
        app(AuditTrail::class)->created(fn () => ReportSchedule::create($values + ['is_active' => true, 'creator_id' => Auth::id(), 'created_by' => $company]));

        return back()->with('success', __('Schedule saved. Nothing is sent: delivery is not built.'));
    }

    public function update(Request $request, ReportSchedule $schedule)
    {
        $this->authorizeSchedules();
        abort_unless((int) $schedule->created_by === (int) creatorId(), 404);
        $values = $this->values($request, (int) $schedule->created_by) + ['is_active' => $request->boolean('is_active', $schedule->is_active)];
        app(AuditTrail::class)->record($schedule, 'changed', fn () => $schedule->update($values));

        return back()->with('success', __('Schedule saved. Nothing is sent: delivery is not built.'));
    }

    private function toggle(Request $request, string $key, bool $old, string $name, string $on, string $off)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        ProvisionalFeatures::refuseSwitchOn((bool) $data['enabled']);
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
            'report' => ['required', 'string', Rule::in(array_keys(FinanceReportRegistry::definitions()))],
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
