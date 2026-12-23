<?php

namespace Workdo\DoubleEntry\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\DoubleEntry\Services\ProfitLossService;
use Workdo\DoubleEntry\Services\AccountingReportExcelExportService;

class ProfitLossController extends Controller
{
    protected $profitLossService;

    public function __construct(ProfitLossService $profitLossService)
    {
        $this->profitLossService = $profitLossService;
    }

    public function index(Request $request)
    {
        if(Auth::user()->can('manage-profit-loss')){
            $currentYear = date('Y');
            $fromDate = $request->from_date ?: "$currentYear-01-01";
            $toDate = $request->to_date ?: "$currentYear-12-31";

            $profitLoss = $this->profitLossService->generateProfitLoss($fromDate, $toDate, $request->query('cost_centre'));

            return Inertia::render('DoubleEntry/ProfitLoss/Index', [
                'profitLoss' => $profitLoss,
                'costCentres' => \Workdo\Account\Services\CostCentres::reportOptions(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function print(Request $request)
    {
        if(Auth::user()->can('print-profit-loss')){
            $currentYear = date('Y');
            $fromDate = $request->from_date ?: "$currentYear-01-01";
            $toDate = $request->to_date ?: "$currentYear-12-31";

            $profitLoss = $this->profitLossService->generateProfitLoss($fromDate, $toDate, $request->query('cost_centre'));

            return Inertia::render('DoubleEntry/ProfitLoss/Print', [
                'profitLoss' => $profitLoss,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function excel(Request $request, AccountingReportExcelExportService $exporter)
    {
        abort_unless(Auth::user()->can('print-profit-loss'), 403);
        $filters = $request->validate(['from_date' => ['required', 'date'], 'to_date' => ['required', 'date', 'after_or_equal:from_date'], 'cost_centre' => ['nullable', 'string', 'max:30']]);
        $report = $this->profitLossService->generateProfitLoss($filters['from_date'], $filters['to_date'], $filters['cost_centre'] ?? null);
        $rows = [];
        foreach ($report['revenue'] as $account) $rows[] = [__('Revenue'), $account->account_code, $account->account_name, (float) $account->balance];
        $rows[] = [__('Total Revenue'), '', '', (float) $report['total_revenue']];
        foreach ($report['expenses'] as $account) $rows[] = [__('Expense'), $account->account_code, $account->account_name, (float) $account->balance];
        $rows[] = [__('Total Expenses'), '', '', (float) $report['total_expenses']];
        $rows[] = [__('Net Profit'), '', '', (float) $report['net_profit']];
        $metadata = [__('Period') => $filters['from_date'].' to '.$filters['to_date']];
        if ($centre = \Workdo\Account\Services\CostCentres::filter($filters['cost_centre'] ?? null)) {
            $metadata[__('Cost Centre')] = $centre->none ? __('Not assigned') : (\Workdo\Account\Models\CostCentre::forCompany()->find($centre->id)?->code ?? __('Unavailable cost centre'));
            $metadata[__('Note')] = $report['notes'][0];
        }
        $path = $exporter->create(__('Profit & Loss'), $metadata,
            [__('Section'), __('Account Code'), __('Account Name'), __('Amount')], $rows, ['D']);
        return response()->download($path, 'PL-'.$filters['from_date'].'-to-'.$filters['to_date'].'.xlsx')->deleteFileAfterSend(true);
    }
}
