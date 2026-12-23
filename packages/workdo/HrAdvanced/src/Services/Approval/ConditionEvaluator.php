<?php

namespace Workdo\HrAdvanced\Services\Approval;

use Workdo\HrAdvanced\Models\HrSetting;

/**
 * Decides whether a conditional step is included. Condition: {field, operator, setting|value}; operators > >= < <= =.
 * The step is included when context[field] <operator> (company setting or literal value). Fail-safe: when the context lacks
 * the field, the setting is empty or anything is not a number, the step is INCLUDED (an approval is never skipped by mistake).
 */
class ConditionEvaluator
{
    public const OPERATORS = ['>', '>=', '<', '<=', '='];

    public function passes(int $companyId, ?array $condition, array $context): bool
    {
        if (!$condition) {
            return true;
        }
        $field = $condition['field'] ?? null;
        $operator = $condition['operator'] ?? null;
        if (!is_string($field) || $field === '' || !in_array($operator, self::OPERATORS, true)) {
            return true;
        }
        $actual = $context[$field] ?? null;
        if (!is_numeric($actual)) {
            return true;
        }
        $limit = isset($condition['setting']) && is_string($condition['setting'])
            ? HrSetting::get($companyId, $condition['setting'], null)
            : ($condition['value'] ?? null);
        if (!is_numeric($limit)) {
            return true;
        }
        $a = (float) $actual;
        $b = (float) $limit;

        return match ($operator) {
            '>' => $a > $b,
            '>=' => $a >= $b,
            '<' => $a < $b,
            '<=' => $a <= $b,
            default => abs($a - $b) < 0.000001,
        };
    }
}
