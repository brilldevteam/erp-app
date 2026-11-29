<?php

namespace Workdo\ProductService\Services;

use InvalidArgumentException;

/**
 * Converts between the units used in recipes (g, ml, Units) and the units raw materials are stocked in (kg, L, pcs).
 */
class UnitConverter
{
    // unit name (lower case) => [family, how many base units one of this unit is]
    private const UNITS = [
        'mg' => ['mass', 0.000001], 'g' => ['mass', 0.001], 'gm' => ['mass', 0.001], 'gram' => ['mass', 0.001], 'grams' => ['mass', 0.001],
        'kg' => ['mass', 1], 'kgs' => ['mass', 1], 'kilogram' => ['mass', 1],
        'ml' => ['volume', 0.001], 'cl' => ['volume', 0.01],
        'l' => ['volume', 1], 'ltr' => ['volume', 1], 'lt' => ['volume', 1], 'litre' => ['volume', 1], 'liter' => ['volume', 1], 'litres' => ['volume', 1],
        'unit' => ['count', 1], 'units' => ['count', 1], 'pcs' => ['count', 1], 'pc' => ['count', 1], 'piece' => ['count', 1],
        'pieces' => ['count', 1], 'box' => ['count', 1], 'each' => ['count', 1],
    ];

    public static function known(?string $unit): bool
    {
        return $unit !== null && isset(self::UNITS[strtolower(trim($unit))]);
    }

    /** Units that can be used in a recipe line, for the recipe screen. */
    public static function recipeUnits(): array
    {
        return ['g', 'kg', 'ml', 'L', 'Units'];
    }

    /**
     * How many $to units equal one $from unit. When the stock unit is unknown or missing the quantity is used as it is.
     */
    public static function factor(string $from, ?string $to): float
    {
        if ($to === null || trim($to) === '') {
            return 1.0;
        }

        $f = self::UNITS[strtolower(trim($from))] ?? null;
        $t = self::UNITS[strtolower(trim($to))] ?? null;

        if ($f === null || $t === null) {
            if (strtolower(trim($from)) === strtolower(trim($to))) {
                return 1.0;
            }
            throw new InvalidArgumentException(__('Unit ":from" cannot be converted to ":to".', ['from' => $from, 'to' => $to]));
        }

        if ($f[0] !== $t[0]) {
            throw new InvalidArgumentException(__('Unit ":from" cannot be converted to ":to".', ['from' => $from, 'to' => $to]));
        }

        return $f[1] / $t[1];
    }
}
