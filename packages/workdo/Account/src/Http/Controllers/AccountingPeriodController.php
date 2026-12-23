<?php

namespace Workdo\Account\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\Account\Services\PeriodCloseCheck;
use Workdo\Account\Services\PeriodLock;

/** Close months, open the last one again, and see who did it. Everything is about the company of the signed-in user. */
class AccountingPeriodController extends Controller
{
    public function __construct(private readonly PeriodLock $lock, private readonly PeriodCloseCheck $check)
    {
    }

    public function index(Request $request)
    {
        if (!Auth::user()->can('view-accounting-periods')) {
            return back()->with('error', __('Permission denied'));
        }

        return Inertia::render('Account/AccountingPeriods/Index', [
            'months' => $this->months(),
            'log' => $this->records()->paginate(10)->withQueryString()->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at->toIso8601String(),
                'user' => $log->user_name ?: __('System'),
                'month' => $this->label($log->document_number),
                'action' => $log->action,
                'reason' => $log->new_values['reason'] ?? null,
                'unfinished' => $log->new_values['unfinished'] ?? null,
            ]),
        ]);
    }

    /** What the user should know before closing up to this month. */
    public function check(string $month)
    {
        abort_unless(Auth::user()->can('close-accounting-periods'), 403);
        $through = $this->lastDay($month);
        $open = array_filter($this->months(), fn ($row) => !$row['closed'] && $row['month'] <= $month);

        return response()->json([
            'first_month' => $open ? end($open)['label'] : null,
            'count' => count($open),
            'unbalanced' => $this->lock->unbalancedJournals((int) creatorId(), '1900-01-01', $through)->all(),
            'unfinished' => $this->check->unfinished((int) creatorId(), $through),
            // Shakir Step 5 stage S11 (PROVISIONAL): open close-checklist tasks are shown only. They do not stop the closing.
            'checklist' => class_exists(\Workdo\DoubleEntry\Services\CloseChecklist::class)
                ? app(\Workdo\DoubleEntry\Services\CloseChecklist::class)->openForClosing((int) creatorId(), array_reverse(array_column($open, 'month')))
                : [],
        ]);
    }

    public function close(Request $request)
    {
        if (!Auth::user()->can('close-accounting-periods')) {
            return back()->with('error', __('Permission denied'));
        }
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'confirmed' => ['boolean']]);

        $unfinished = $this->check->unfinished((int) creatorId(), $this->lastDay($data['month']));
        if ($unfinished && !($data['confirmed'] ?? false)) {
            return back()->with('error', __('There are unfinished documents. Check them and confirm the closing.'));
        }

        return $this->run(
            fn () => $this->lock->close($data['month'], implode(', ', array_map(fn ($item) => "{$item['label']}: {$item['count']}", $unfinished))),
            __('The books are closed up to the end of :month.', ['month' => $this->label($data['month'])])
        );
    }

    public function reopen(Request $request)
    {
        if (!Auth::user()->can('reopen-accounting-periods')) {
            return back()->with('error', __('Permission denied'));
        }
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->run(fn () => $this->lock->reopen($data['month'], $data['reason']), __(':month is open again.', ['month' => $this->label($data['month'])]));
    }

    private function run(\Closure $work, string $success)
    {
        try {
            $work();
        } catch (\RuntimeException $exception) {
            if ($exception instanceof \PDOException) {
                throw $exception;
            }

            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $success);
    }

    /** From the first month with a posted journal to this month, the newest first. */
    private function months(): array
    {
        $row = DB::table('accounting_period_locks')->where('company_id', creatorId())->first();
        $through = $row?->closed_through ? substr($row->closed_through, 0, 7) : null;
        $thisMonth = CarbonImmutable::now()->startOfMonth();
        $first = DB::table('journal_entries')->where('created_by', creatorId())->where('status', 'posted')->min('journal_date');
        $first = min(array_filter([$row?->closed_from, $first, $thisMonth->toDateString()]));
        // The newest record of a month tells who closed it.
        $closed = $through ? $this->records()->where('action', 'closed')->get()->unique('document_number')->keyBy('document_number') : collect();

        $months = [];
        for ($month = $thisMonth; $month >= CarbonImmutable::parse($first)->startOfMonth(); $month = $month->subMonth()) {
            $key = $month->format('Y-m');
            $isClosed = $through !== null && $key <= $through;
            $months[] = [
                'month' => $key,
                'label' => $this->label($key),
                'closed' => $isClosed,
                'over' => $month < $thisMonth,
                'last_closed' => $key === $through,
                'by' => $isClosed ? ($closed[$key]->user_name ?? null) : null,
                'at' => $isClosed ? ($closed[$key] ?? null)?->created_at?->toIso8601String() : null,
            ];
        }

        return $months;
    }

    private function records()
    {
        return AuditLog::where('company_id', creatorId())->where('document_type', 'accounting_period')->orderByDesc('id');
    }

    private function lastDay(string $month): string
    {
        abort_unless((bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month), 404);

        return CarbonImmutable::createFromFormat('!Y-m', $month)->endOfMonth()->toDateString();
    }

    private function label(string $month): string
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month)->locale(app()->getLocale())->translatedFormat('F Y');
    }
}
