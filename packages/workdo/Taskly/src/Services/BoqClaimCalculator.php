<?php

namespace Workdo\Taskly\Services;

/**
 * Money rules of a progress claim, pure (no database) so they can be tested on their own.
 * Each BOQ line has a contract amount (quantity x rate). A claim states the CUMULATIVE percent complete of every line;
 * "this claim" is the cumulative amount minus what earlier certified claims already paid for. Retention is a percent of
 * this claim's gross. Everything is rounded to 2 decimals per line, so totals are exactly the sum of the lines.
 */
class BoqClaimCalculator
{
    public static function amount(float $quantity, float $rate): float
    {
        return round($quantity * $rate, 2);
    }

    /**
     * Percent of a line already paid, as shown on the claim (2 decimals). 100 only when it is really paid in full, so a
     * small rest can still be claimed.
     */
    public static function percentOf(float $paid, float $contract): float
    {
        if ($contract <= 0) {
            return 0.0;
        }

        return $paid >= $contract ? 100.0 : min(99.99, round($paid / $contract * 100, 2));
    }

    /**
     * @param  array<int,array{contract_amount:float,previous_amount:float,cumulative_percent:float}>  $lines  keyed by BOQ item id
     * @return array{lines:array,gross_cumulative:float,previous_cumulative:float,gross_this_claim:float,retention_this_claim:float,net_due:float}
     */
    public static function calculate(array $lines, float $retentionPercent): array
    {
        $out = [];
        $cum = $prev = $thisClaim = 0.0;
        foreach ($lines as $id => $l) {
            $percent = max(0.0, min(100.0, (float) $l['cumulative_percent']));
            $previous = round((float) $l['previous_amount'], 2);
            // A line left at the percent it was already paid claims nothing: 2 decimals of a percent are not exact money.
            $cumulative = $percent < 100 && abs($percent - self::percentOf($previous, (float) $l['contract_amount'])) < 0.005
                ? $previous
                : max($previous, round($l['contract_amount'] * $percent / 100, 2));
            $out[$id] = [
                'contract_amount' => round((float) $l['contract_amount'], 2),
                'cumulative_percent' => $percent,
                'cumulative_amount' => $cumulative,
                'previous_amount' => $previous,
                'this_amount' => round($cumulative - $previous, 2),
            ];
            $cum += $cumulative;
            $prev += $previous;
            $thisClaim += $cumulative - $previous;
        }
        $gross = round($thisClaim, 2);
        $retention = round($gross * max(0.0, min(100.0, $retentionPercent)) / 100, 2);

        return [
            'lines' => $out,
            'gross_cumulative' => round($cum, 2),
            'previous_cumulative' => round($prev, 2),
            'gross_this_claim' => $gross,
            'retention_this_claim' => $retention,
            'net_due' => round($gross - $retention, 2),
        ];
    }
}
