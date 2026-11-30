<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Number\NumericComparator;
use DateTimeImmutable;

/** @internal Ordering of finite decimal numbers or date/time values. */
final class OrderedValues
{
    private function __construct() {}

    public static function compare(
        #[\SensitiveParameter] mixed $left,
        #[\SensitiveParameter] mixed $right,
        DateTimeImmutable $now,
    ): ?int {
        $numeric = NumericComparator::tryCompareDecimal($left, $right);
        if ($numeric !== null) {
            return $numeric;
        }

        $leftDate = DateValues::parse($left, $now, timestamps: false);
        $rightDate = DateValues::parse($right, $now, timestamps: false);

        return $leftDate !== null && $rightDate !== null ? $leftDate <=> $rightDate : null;
    }
}
