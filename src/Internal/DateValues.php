<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Clock\DateTimeParser;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** @internal Bridges mixed validation values to Clock's strict parsing operations. */
final class DateValues
{
    public static function absolute(#[\SensitiveParameter] mixed $value, DateTimeZone $zone, bool $timestamps = true): ?DateTimeImmutable
    {
        return is_string($value) || $value instanceof DateTimeInterface || ($timestamps && is_int($value))
            ? DateTimeParser::tryParseAbsolute($value, $zone)
            : null;
    }

    public static function parse(#[\SensitiveParameter] mixed $value, DateTimeImmutable $now, bool $relative = true, bool $timestamps = true): ?DateTimeImmutable
    {
        return self::absolute($value, $now->getTimezone(), $timestamps)
            ?? ($relative && is_string($value) ? DateTimeParser::tryParseRelative($value, $now) : null);
    }

    /**
     * Compare an instant with a reference shifted by exact elapsed seconds.
     * Compare the mathematical bound rather than constructing a DateTime:
     * PHP's interval arithmetic can wrap at native timestamp boundaries.
     */
    public static function compareShifted(#[\SensitiveParameter] DateTimeImmutable $value, #[\SensitiveParameter] DateTimeImmutable $reference, int $seconds): int
    {
        if ($seconds === 0) {
            return $value <=> $reference;
        }
        $base = $reference->getTimestamp();
        if ($seconds > 0 && $base > PHP_INT_MAX - $seconds) {
            return -1;
        }
        if ($seconds < 0 && $base < PHP_INT_MIN - $seconds) {
            return 1;
        }
        $order = $value->getTimestamp() <=> ($base + $seconds);

        return $order !== 0 ? $order : ((int) $value->format('u') <=> (int) $reference->format('u'));
    }
}
