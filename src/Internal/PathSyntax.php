<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use InvalidArgumentException;

use function in_array;
use function str_contains;
use function strlen;

/** @internal Shared syntax for concrete paths and rule patterns. */
final class PathSyntax
{
    /** A configured cross-field reference must name a field or pattern. */
    public static function assertReference(string $reference): void
    {
        if ($reference === '') {
            throw new InvalidArgumentException('A field reference is required.');
        }
        self::parse($reference, true);
    }

    /** @return ($allowWildcard is false ? non-empty-list<string> : non-empty-list<string|null>) Null represents a wildcard. */
    public static function parse(string $path, bool $allowWildcard = false): array
    {
        if (!str_contains($path, '\\') && !str_contains($path, '*')) {
            return explode('.', $path);
        }

        $segments = [];
        $segment = '';
        $wildcard = false;
        $length = strlen($path);

        for ($i = 0; $i < $length; ++$i) {
            $char = $path[$i];
            if ($char === '\\') {
                if (++$i >= $length || !in_array($path[$i], ['\\', '.', '*'], true)) {
                    throw new InvalidArgumentException('Invalid field path escape.');
                }
                $segment .= $path[$i];
            } elseif ($char === '.') {
                $segments[] = $wildcard ? self::wildcard($segment, $allowWildcard) : $segment;
                $segment = '';
                $wildcard = false;
            } elseif ($char === '*') {
                $wildcard = true;
                $segment .= '*';
            } else {
                $segment .= $char;
            }
        }

        $segments[] = $wildcard ? self::wildcard($segment, $allowWildcard) : $segment;
        return $segments;
    }

    private static function wildcard(string $value, bool $allowWildcard): null
    {
        if ($allowWildcard && $value === '*') {
            return null;
        }
        throw new InvalidArgumentException('A wildcard must occupy an entire pattern segment; escape literal stars.');
    }

    /** @param non-empty-list<string> $segments */
    public static function encode(array $segments): string
    {
        if (count($segments) === 1) {
            return self::encodeSegment($segments[0]);
        }

        return implode('.', array_map(self::encodeSegment(...), $segments));
    }

    public static function encodeSegment(string $segment): string
    {
        return strtr($segment, ['\\' => '\\\\', '.' => '\.', '*' => '\*']);
    }
}
