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
    public static function resolve(#[\SensitiveParameter] array $data, string|FieldPath $reference, ?FieldPath $relativeTo = null): FieldValue
    {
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

        $value = $data;
        foreach ($path->segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return FieldValue::missing($path);
            }
            $value = $value[$segment];
        }

        return FieldValue::present($path, $value);
    }
}
