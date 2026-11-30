<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\RuleBudgetInterface;
use Componenta\Validation\WorkType;

/** @internal Conservative cumulative cost estimate, not a precision or time limit. */
final class DivisibilityWork
{
    private function __construct() {}

    public static function charge(RuleBudgetInterface $budget, #[\SensitiveParameter] mixed $value, int|float|string $divisor): void
    {
        if ((is_int($value) && is_int($divisor))
            || (!is_int($value) && !is_float($value) && !is_string($value))
            || (is_float($value) && !is_finite($value))) {
            return;
        }

        $remaining = $budget->remaining(WorkType::Divisibility);
        if ($remaining === null) {
            return;
        }

        $left = self::width($value);
        $right = self::width($divisor);
        // Preflight the product against the remaining quota, without overflowing.
        $quotient = intdiv($remaining, $right);
        if ($right > $quotient || $left > $quotient - $right) {
            throw new ValidationLimitExceeded('maxDivisibilityWork');
        }

        $budget->consume(WorkType::Divisibility, ($left + $right) * $right);
    }

    private static function width(int|float|string $value): int
    {
        return is_float($value) ? 32 : max(1, strlen((string) $value));
    }
}
