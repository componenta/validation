<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Native PHP equality for supported acyclic array values. */
final class ValueEquality
{
    private function __construct() {}

    public static function matches(
        #[\SensitiveParameter] mixed $left,
        #[\SensitiveParameter] mixed $right,
        bool $strict,
    ): bool {
        ValidationData::assertAcyclic($left);
        ValidationData::assertAcyclic($right);
        return self::matchesSnapshot($left, $right, $strict);
    }

    /** Both operands originate from checked field/context snapshots. */
    public static function matchesSnapshot(
        #[\SensitiveParameter] mixed $left,
        #[\SensitiveParameter] mixed $right,
        bool $strict,
    ): bool {
        return $strict ? $left === $right : $left == $right;
    }
}
