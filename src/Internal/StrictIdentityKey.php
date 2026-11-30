<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Collision-free keys for reflexive non-array PHP strict equality. */
final class StrictIdentityKey
{
    private function __construct() {}

    /** Arrays require native comparison; NAN never equals itself. */
    public static function of(#[\SensitiveParameter] mixed $value): ?string
    {
        return match (true) {
            is_int($value) => 'i:' . $value,
            is_string($value) => 's:' . $value,
            is_float($value) => is_nan($value) ? null : 'f:' . pack('d', $value == 0.0 ? 0.0 : $value),
            is_bool($value) => $value ? 'b:1' : 'b:0',
            is_object($value) => 'o:' . spl_object_id($value),
            is_resource($value), gettype($value) === 'resource (closed)' => 'r:' . (int) $value,
            is_array($value) => null,
            default => 'null',
        };
    }
}
