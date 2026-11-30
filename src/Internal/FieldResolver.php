<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use InvalidArgumentException;

/** @internal Resolves references consistently for all rules. */
final class FieldResolver
{
    /**
     * Wildcard references bind at the same path position. Preceding segments
     * must match the current field's concrete prefix.
     */
    /** @param array<array-key, mixed> $data */
    public static function resolve(#[\SensitiveParameter] array $data, string|FieldPath $reference, ?FieldPath $relativeTo = null): FieldValue
    {
        return self::lookup($data, $reference, $relativeTo, false);
    }

    /**
     * Resolve data already owned by a RuleContext, without copying a selected subarray.
     * @param array<array-key, mixed> $data
     */
    public static function resolveSnapshot(#[\SensitiveParameter] array $data, string|FieldPath $reference, ?FieldPath $relativeTo = null): FieldValue
    {
        return self::lookup($data, $reference, $relativeTo, true);
    }

    /** @param array<array-key, mixed> $data */
    private static function lookup(
        #[\SensitiveParameter] array $data,
        string|FieldPath $reference,
        ?FieldPath $relativeTo,
        bool $owned,
    ): FieldValue {
        if ($reference instanceof FieldPath) {
            $path = $reference;
        } else {
            $segments = PathSyntax::parse($reference, true);
            $bound = [];
            foreach ($segments as $index => $segment) {
                if ($segment === null) {
                    if ($relativeTo === null || !array_key_exists($index, $relativeTo->segments)
                        || $bound !== array_slice($relativeTo->segments, 0, $index)
                    ) {
                        throw new InvalidArgumentException('Unbound wildcard field reference.');
                    }
                    $segment = $relativeTo->segments[$index];
                }
                $bound[] = $segment;
            }
            $path = FieldPath::fromSegments($bound);
        }

        [$present, $value] = self::readValue($data, $path);
        if (!$present) {
            return FieldValue::missing($path);
        }
        return $owned ? FieldValue::fromSnapshot($path, $value) : FieldValue::present($path, $value);
    }

    /**
     * Read a concrete path without constructing a field snapshot.
     * For local rule evaluation only; borrowed array identities are retained.
     *
     * @param array<array-key, mixed> $data
     * @return array{bool, mixed}
     */
    public static function readValue(#[\SensitiveParameter] array $data, FieldPath $path): array
    {
        $value = $data;
        foreach ($path->segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return [false, null];
            }
            $value = $value[$segment];
        }

        return [true, $value];
    }
}
