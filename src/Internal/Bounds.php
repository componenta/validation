<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use InvalidArgumentException;

/** @internal Inclusive bounds for counts and string lengths. */
final class Bounds
{
    private function __construct() {}

    /** @return array{?int, ?int} */
    public static function normalize(?int $min, ?int $max, ?int $exact): array
    {
        if (($min !== null && $min < 0) || ($max !== null && $max < 0) || ($exact !== null && $exact < 0)) {
            throw new InvalidArgumentException('Bounds must be nonnegative.');
        }
        if ($exact !== null && ($min !== null || $max !== null)) {
            throw new InvalidArgumentException('An exact bound cannot be combined with min or max.');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new InvalidArgumentException('Minimum bound exceeds maximum.');
        }
        if ($min === null && $max === null && $exact === null) {
            throw new InvalidArgumentException('At least one of min, max, or exact must be specified');
        }

        return [$exact ?? $min, $exact ?? $max];
    }
}
