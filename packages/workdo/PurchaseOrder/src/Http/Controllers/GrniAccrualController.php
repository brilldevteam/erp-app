<?php

namespace Workdo\PurchaseOrder\Http\Controllers;

use App\Http\Controllers\Controller;
use Workdo\Account\Exceptions\PeriodClosedException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniAccrual;

/** Finance phase 2 D1c (PROVISIONAL): month-end GRNI accrual preview, post and cancel. */
class GrniAccrualController extends Controller
{
    public function index(Request $request, GrniAccrual $accrual)
    {
        $this->authorizeAccrual();
        $company = creatorId();
        $default = CarbonImmutable::now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $periodEnd = (string) $request->query('period_end', $default);
        try {
            $periodEnd = GrniAccrual::periodEnd($periodEnd);
        } catch (\Illuminate\Validation\ValidationException) {
            $periodEnd = $default;
        }

        return Inertia::render('PurchaseOrder/GoodsReceipts/Accrual', [
            'periodEnd' => $periodEnd,
            'enabled' => GoodsReceiptPolicy::enabled($company),
            'preview' => GoodsReceiptPolicy::enabled($company) ? $accrual->snapshot($company, $periodEnd) : ['lines' => [], 'total' => 0, 'unknown' => []],
            'runs' => DB::table('grni_accrual_runs as r')
                ->leftJoin('journal_entries as j', 'j.id', '=', 'r.journal_id')->leftJoin('journal_entries as rj', 'rj.id', '=', 'r.reversal_journal_id')
                ->where('r.company_id', $company)->orderByDesc('r.period_end')->orderByDesc('r.id')->limit(50)
                ->get(['r.id', 'r.period_end', 'r.reversal_date', 'r.total', 'r.status', 'r.cancel_reason', 'j.journal_number as journal', 'rj.journal_number as reversal']),
        ]);
    }

    public function store(Request $request, GrniAccrual $accrual)
    {
        $this->authorizeAccrual();
        $data = $request->validate(['period_end' => 'required|date']);
        try {
            $run = $accrual->post(creatorId(), $data['period_end']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('goods-receipts.accrual', ['period_end' => $run->period_end])
            ->with('success', __('GRNI accrual of :amount posted for :date, reversed on :reversal.', ['amount' => number_format((float) $run->total, 2), 'date' => $run->period_end, 'reversal' => $run->reversal_date]));
    }

    public function cancel(Request $request, int $run, GrniAccrual $accrual)
    {
        $this->authorizeAccrual();
        $data = $request->validate(['cancel_reason' => 'required|string|max:500']);
        try {
            $accrual->cancel(creatorId(), $run, $data['cancel_reason']);
        } catch (PeriodClosedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('The GRNI accrual is cancelled.'));
    }

    private function authorizeAccrual(): void
    {
        abort_unless(Auth::user()->can('post-grni-accrual'), 403);
    }
}
