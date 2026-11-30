<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Mime\MimeType;
use Componenta\Number\NumberParser;
use Componenta\Number\NumericComparator;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Lookup\RecordLookupInterface;
use DateTimeInterface;
use InvalidArgumentException;

/** @internal Built-in argument contracts; custom factories own their own contracts. */
final class RuleArguments
{
    /**
     * @param array{0: int, 1: list<string>, 2?: string} $signature
     * Minimum arity, fixed parameter types and optional variadic type.
     * A question mark admits null.
     */
    public static function normalize(string $name, array $signature, array $arguments): array
    {
        [$min, $types, $variadic] = array_pad($signature, 3, null);
        $count = count($arguments);
        if ($count < $min || ($variadic === null && $count > count($types))) {
            throw new InvalidArgumentException('Invalid number of arguments for ' . $name . '.');
        }

        foreach ($arguments as $index => $value) {
            $type = $types[$index] ?? $variadic;
            $nullable = str_starts_with($type, '?');
            $type = ltrim($type, '?');
            if ($nullable && $value === null) {
                $arguments[$index] = null;
                continue;
            }

            $valid = match ($type) {
                'rule' => $value instanceof RuleInterface,
                'lookup' => $value instanceof RecordLookupInterface || (is_string($value) && $value !== ''),
                'bool' => is_bool($value),
                'int' => is_int($value),
                'key' => is_int($value) || is_string($value),
                'text', 'field' => is_string($value) && $value !== '',
                'mime' => $value instanceof MimeType || (is_string($value) && $value !== ''),
                'date' => (is_string($value) && $value !== '') || $value instanceof DateTimeInterface,
                'absolute_date' => is_int($value) || (is_string($value) && $value !== '') || $value instanceof DateTimeInterface,
                'number' => NumericComparator::isNumeric($value),
                'size' => is_int($value) || (is_string($value) && $value !== ''),
                'value' => $value === null || is_string($value) || is_int($value) || is_bool($value)
                    || (is_float($value) && is_finite($value)),
            };

            if (!$valid) {
                throw new InvalidArgumentException('Invalid argument ' . ($index + 1) . ' for ' . $name . '.');
            }
            if ($type === 'field') {
                PathSyntax::assertReference($value);
            }
            $arguments[$index] = $value;
        }

        return $arguments;
    }

    /** Parse a native numeric literal without losing its decimal value. */
    public static function nativeNumber(string $value): int|float
    {
        $number = NumberParser::tryParse($value);
        if ($number === null || NumericComparator::compareDecimal($number, $value) !== 0) {
            throw new InvalidArgumentException('Number cannot be represented exactly as a native value; quote exact decimal strings.');
        }
        return $number;
    }
}
