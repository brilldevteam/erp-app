<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrLoanInstalment;

/**
 * Loans by month: issued (approved loans), repaid (instalments collected) and the outstanding balance at the end of each month
 * (issued minus repaid since the beginning). Amounts are masked without view-hra-sensitive-data; counts are not.
 */
class LoansReport extends AbstractReport
{
    public function key(): string
    {
        return 'loans';
    }

    public function title(): string
    {
        return __('Loans');
    }

    public function titleAr(): string
    {
        return 'القروض';
    }

    public function permission(): string
    {
        return 'view-hra-loans';
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        $money = $this->canSeeMoney($user);
        [$from, $to] = [$filters['date_from'], $filters['date_to']];
        $issuedDate = 'coalesce(l.approved_on, DATE(l.created_at))';

        $loans = fn () => $this->employees($companyId, $user, $filters)
            ->join('hra_loans as l', function ($join) use ($companyId) {
                $join->on('l.employee_id', '=', 'e.id')->where('l.created_by', '=', $companyId);
            })->where('l.status', '!=', 'cancelled');
        $repaid = fn () => $this->employees($companyId, $user, $filters)
            ->join('hra_loans as l', function ($join) use ($companyId) {
                $join->on('l.employee_id', '=', 'e.id')->where('l.created_by', '=', $companyId);
            })
            ->join('hra_loan_instalments as i', 'i.loan_id', '=', 'l.id')->where('i.created_by', $companyId)
            ->where('l.status', '!=', 'cancelled')->where('i.status', 'paid')->whereNotNull('i.paid_at');

        $issued = $loans()->whereRaw("{$issuedDate} between ? and ?", [$from, $to])
            ->selectRaw($this->month($issuedDate) . ' as m, count(*) as c, coalesce(sum(l.approved_amount), 0) as amount')->groupBy('m')->get()->keyBy('m');
        $paid = $repaid()->whereBetween('i.paid_at', [$this->startOfDay($from), $this->endOfDay($to)])
            ->selectRaw($this->month('i.paid_at') . ' as m, count(*) as c, coalesce(sum(i.amount), 0) as amount')->groupBy('m')->get()->keyBy('m');

        $opening = (float) $loans()->whereRaw("{$issuedDate} < ?", [$from])->sum('l.approved_amount')
            - (float) $repaid()->where('i.paid_at', '<', $this->startOfDay($from))->sum('i.amount');

        $rows = [];
        $points = [];
        $issuedTotal = $paidTotal = 0.0;
        $issuedCount = $paidCount = 0;
        $running = $opening;
        foreach (ReportFilters::months($from, $to) as $month) {
            $i = (float) ($issued[$month]->amount ?? 0);
            $p = (float) ($paid[$month]->amount ?? 0);
            $running += $i - $p;
            $issuedTotal += $i;
            $paidTotal += $p;
            $issuedCount += (int) ($issued[$month]->c ?? 0);
            $paidCount += (int) ($paid[$month]->c ?? 0);
            $rows[] = [
                'month' => $month, 'issued_count' => (int) ($issued[$month]->c ?? 0), 'issued_amount' => $this->money($i, $money),
                'repaid_count' => (int) ($paid[$month]->c ?? 0), 'repaid_amount' => $this->money($p, $money), 'outstanding' => $this->money(max(0, $running), $money),
            ];
            $points[] = ['label' => $month, 'value' => round(max(0, $running), 2)];
        }

        $openBalance = (float) $this->employees($companyId, $user, $filters)
            ->join('hra_loans as l', function ($join) use ($companyId) {
                $join->on('l.employee_id', '=', 'e.id')->where('l.created_by', '=', $companyId);
            })->where(fn ($q) => $q->where('l.status', 'active')->orWhere(fn ($w) => $w->where('l.status', 'settled_early')->where('l.balance', '>', 0)))
            ->sum('l.balance');
        $openCount = (int) $this->employees($companyId, $user, $filters)
            ->join('hra_loans as l', function ($join) use ($companyId) {
                $join->on('l.employee_id', '=', 'e.id')->where('l.created_by', '=', $companyId);
            })->where(fn ($q) => $q->where('l.status', 'active')->orWhere(fn ($w) => $w->where('l.status', 'settled_early')->where('l.balance', '>', 0)))
            ->count();

        $result = [
            'columns' => [
                ['key' => 'month', 'label' => __('Month'), 'type' => 'text'],
                ['key' => 'issued_count', 'label' => __('Loans issued'), 'type' => 'number'],
                ['key' => 'issued_amount', 'label' => __('Amount issued'), 'type' => 'money'],
                ['key' => 'repaid_count', 'label' => __('Instalments repaid'), 'type' => 'number'],
                ['key' => 'repaid_amount', 'label' => __('Amount repaid'), 'type' => 'money'],
                ['key' => 'outstanding', 'label' => __('Outstanding at month end'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => [
                'month' => __('Total'), 'issued_count' => $issuedCount, 'issued_amount' => $this->money($issuedTotal, $money),
                'repaid_count' => $paidCount, 'repaid_amount' => $this->money($paidTotal, $money), 'outstanding' => $this->money($openBalance, $money),
                'open_loans' => $openCount,
            ],
            'masked' => !$money,
        ];
        if ($money) {
            $result['chart'] = $this->chart('line', [$this->series(__('Outstanding at month end'), $points)]);
        }

        return $result;
    }
}
