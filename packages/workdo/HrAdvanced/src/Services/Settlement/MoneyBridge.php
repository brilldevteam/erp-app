<?php

namespace Workdo\HrAdvanced\Services\Settlement;

use Illuminate\Support\Collection;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * The settlement's only contact with the loan and end-of-service services (built next to it). Everything goes through here so the
 * settlement still works (without loans, with the built-in end-of-service rule) when those services are not installed.
 *
 * Loan service contract (any of LoanBalanceService / LoanService in Services\Money): openLoans(companyId, employeeId) => collection of loans
 * with ->id and ->balance; markMovedToSettlement(loan, settlementId); restoreFromSettlement(loan).
 * End-of-service contract: EndOfServiceCalculator::estimate(companyId, basic, joiningDate, asOfDate, unpaidDays) =>
 * ['years' => float, 'amount' => float, 'eligible' => bool, 'days_per_year' => float].
 */
class MoneyBridge
{
    private const MONEY_NS = 'Workdo\\HrAdvanced\\Services\\Money\\';
    private const LOAN_SERVICES = ['LoanBalanceService', 'LoanService'];

    /** @return array{years: float, amount: float, eligible: bool, days_per_year: float, source: string} */
    public function endOfService(int $companyId, float $basic, mixed $joining, mixed $asOf, float $unpaidDays): array
    {
        $class = self::MONEY_NS . 'EndOfServiceCalculator';
        if (class_exists($class) && method_exists($class, 'estimate')) {
            $method = new \ReflectionMethod($class, 'estimate');
            $result = $method->isStatic() ? $class::estimate($companyId, $basic, $joining, $asOf, $unpaidDays) : app($class)->estimate($companyId, $basic, $joining, $asOf, $unpaidDays);

            return [
                'years' => round((float) ($result['years'] ?? 0), 2), 'amount' => round((float) ($result['amount'] ?? 0), 2),
                'eligible' => (bool) ($result['eligible'] ?? false), 'days_per_year' => (float) ($result['days_per_year'] ?? 0), 'source' => 'calculator',
            ];
        }

        return $this->builtIn($companyId, $basic, $joining, $asOf, $unpaidDays);
    }

    /** Same rule as the Release 1 estimate: basic / month days x days per year x years of service, nothing below the minimum service. */
    private function builtIn(int $companyId, float $basic, mixed $joining, mixed $asOf, float $unpaidDays): array
    {
        $perYear = MoneySettings::number($companyId, 'eos_days_per_year') ?? 21.0;
        $monthDays = MoneySettings::number($companyId, 'eos_month_days') ?: 30.0;
        $yearDays = MoneySettings::number($companyId, 'eos_year_days') ?: 365.0;
        $min = MoneySettings::number($companyId, 'eos_min_service_days') ?? 365.0;
        try {
            $from = \Carbon\Carbon::parse($joining)->startOfDay();
            $to = \Carbon\Carbon::parse($asOf)->startOfDay();
        } catch (\Throwable) {
            return ['years' => 0.0, 'amount' => 0.0, 'eligible' => false, 'days_per_year' => $perYear, 'source' => 'built_in'];
        }
        $serviceDays = max(0.0, (float) $from->diffInDays($to) + 1 - $unpaidDays);
        $years = round($serviceDays / $yearDays, 2);
        $eligible = $serviceDays >= $min && $basic > 0;

        return [
            'years' => $years, 'amount' => $eligible ? round($basic / $monthDays * $perYear * $serviceDays / $yearDays, 2) : 0.0,
            'eligible' => $eligible, 'days_per_year' => $perYear, 'source' => 'built_in',
        ];
    }

    /** @return Collection<int, object> open loans, each with ->id and ->balance */
    public function openLoans(int $companyId, int $employeeId): Collection
    {
        $loans = $this->callLoan('openLoans', [$companyId, $employeeId]);

        return collect($loans ?? [])->filter(fn ($loan) => (float) ($loan->balance ?? 0) > 0)->values();
    }

    public function markMoved(object $loan, int $settlementId, ?\App\Models\User $actor = null): void
    {
        $this->callLoan('markMovedToSettlement', [$loan, $settlementId, $actor]);
    }

    public function restoreMoved(object $loan, ?\App\Models\User $actor = null): void
    {
        $this->callLoan('restoreFromSettlement', [$loan, $actor]);
    }

    public function hasLoans(): bool
    {
        foreach (self::LOAN_SERVICES as $short) {
            if (class_exists(self::MONEY_NS . $short) && method_exists(self::MONEY_NS . $short, 'openLoans')) {
                return true;
            }
        }

        return false;
    }

    private function callLoan(string $method, array $args): mixed
    {
        foreach (self::LOAN_SERVICES as $short) {
            $class = self::MONEY_NS . $short;
            if (class_exists($class) && method_exists($class, $method)) {
                $ref = new \ReflectionMethod($class, $method);

                return $ref->isStatic() ? $class::$method(...$args) : app($class)->$method(...$args);
            }
        }

        return null;
    }
}
