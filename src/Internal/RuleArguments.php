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
    public static function normalize(string $name, array $signature, array $arguments, bool $legacy = false): array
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
            if ($legacy && $nullable && $value === '') {
                $value = null;
            }
            // Historically file:0,MIME meant no size bound. Call syntax and
            // named construction distinguish null (unbounded) from zero.
            if ($legacy && $name === 'file' && $index === 0 && $value === '0') {
                $value = null;
            }
            if ($nullable && $value === null) {
                $arguments[$index] = null;
                continue;
            }

            if ($legacy && is_string($value)) {
                $value = match ($type) {
                    'int' => self::integer($value),
                    'bool' => self::boolean($name, $value),
                    'value' => in_array($name, ['required_if', 'prohibited_if', 'required_unless', 'prohibited_unless', 'exclude_if', 'when'], true)
                        ? self::conditionValue($value) : $value,
                    default => $value,
                };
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

    public static function conditionValue(string $value): mixed
    {
        return match (strtolower($value)) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => is_numeric($value)
                ? self::nativeNumber($value)
                : $value,
        };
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

    private static function integer(string $value): int
    {
        if (preg_match('/\A[+-]?[0-9]+\z/', $value) !== 1) {
            throw new InvalidArgumentException('Expected an integer argument.');
        }
        return NumberParser::tryParseInt($value) ?? throw new InvalidArgumentException('Integer argument is outside the native range.');
    }

    private static function boolean(string $name, string $value): bool
    {
        $true = match ($name) {
            'int', 'float', 'boolean' => ['true', '1', 'strict'],
            'array' => ['true', '1', 'list'],
            'alpha', 'alpha_num', 'alpha_dash' => ['true', '1', 'ascii'],
            default => ['true', '1'],
        };
        $value = strtolower($value);
        if (in_array($value, $true, true)) {
            return true;
        }
        if (in_array($value, ['false', '0'], true)) {
            return false;
        }
        throw new InvalidArgumentException('Expected a boolean argument for ' . $name . '.');
    }
}
