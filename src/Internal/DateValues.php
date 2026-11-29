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
}
