<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Render scalar diagnostics without implicit nonfinite float conversion. */
final class ScalarLabel
{
    private function __construct() {}

    public static function stringify(#[\SensitiveParameter] string|int|float|bool $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_float($value)) {
            // PHP 8.5 reports a warning when a NAN is coerced to string.
            // Preserve the established diagnostic spelling on every runtime.
            if (is_nan($value)) {
                return 'NAN';
            }
            if (is_infinite($value)) {
                return $value < 0.0 ? '-INF' : 'INF';
            }
        }
        return (string) $value;
    }
}
