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
     * Each signature contains the minimum arity, fixed parameter types and
     * optionally the variadic parameter type. A question mark admits null.
     */
    private const array SIGNATURES = [
        'allof' => [1, [], 'rule'],
        'oneof' => [1, [], 'rule'],
        'sequential' => [1, [], 'rule'],
        'arrayof' => [1, ['rule']],
        'nullable' => [1, ['rule']],
        'sometimes' => [1, ['rule']],
        'required' => [0, []],
        'present' => [0, []],
        'missing' => [0, []],
        'is_null' => [0, []],
        'not_null' => [0, []],
        'filled' => [0, []],
        'accepted' => [0, []],
        'starts_with' => [1, [], 'text'],
        'ends_with' => [1, [], 'text'],
        'contains' => [1, [], 'text'],
        'ascii' => [0, []],
        'lowercase' => [0, []],
        'uppercase' => [0, []],
        'hostname' => [0, []],
        'mac_address' => [0, []],
        'hex_color' => [0, []],
        'semver' => [0, []],
        'ulid' => [0, []],
        'luhn' => [0, []],
        'isbn' => [0, []],
        'bic' => [0, []],
        'country' => [0, []],
        'currency' => [0, []],
        'language' => [0, []],
        'locale' => [0, []],
        'iban' => [0, []],
        'file_extension' => [1, [], 'text'],
        'image' => [0, []],
        'image_dimensions' => [1, ['?int', '?int', '?int', '?int', '?int']],
        'aspect_ratio' => [2, ['int', 'int']],
        'declined' => [0, []],
        'prohibited' => [0, []],
        'literal' => [1, ['value']],
        'required_unless' => [2, ['field', 'value']],
        'prohibited_unless' => [2, ['field', 'value']],
        'in' => [1, [], 'value'],
        'not_in' => [1, [], 'value'],
        'string' => [0, []],
        'int' => [0, ['bool']],
        'array' => [0, ['bool']],
        'numeric' => [0, []],
        'float' => [0, ['bool']],
        'digits' => [1, ['int', '?int']],
        'decimal' => [1, ['int', '?int']],
        'multiple_of' => [1, ['number']],
        'json' => [0, ['int']],
        'enum' => [1, ['text']],
        'boolean' => [0, ['bool']],
        'email' => [0, []],
        'url' => [0, [], 'text'],
        'regex' => [1, ['text', '?text']],
        'not_regex' => [1, ['text', '?text']],
        'uuid' => [0, ['?int', 'bool', 'bool']],
        'ip' => [0, ['?int']],
        'cidr' => [0, ['?int', 'bool']],
        'alpha' => [0, ['bool']],
        'alpha_num' => [0, ['bool']],
        'alpha_dash' => [0, ['bool']],
        'length' => [1, ['?int', '?int', '?int']],
        'phone' => [0, ['?text']],
        'range' => [1, ['?number', '?number']],
        'min' => [1, ['number']],
        'max' => [1, ['number']],
        'positive' => [0, ['bool']],
        'negative' => [0, ['bool']],
        'equals' => [1, ['field', 'bool']],
        'not_equals' => [1, ['field', 'bool']],
        'gt' => [1, ['field', 'bool']],
        'gte' => [1, ['field']],
        'lt' => [1, ['field', 'bool']],
        'lte' => [1, ['field']],
        'confirmed' => [0, ['field']],
        'date' => [0, ['bool']],
        'date_time' => [0, []],
        'date_range' => [1, ['?absolute_date', '?absolute_date', 'text']],
        'time' => [0, []],
        'timezone' => [0, []],
        'date_format' => [1, ['text']],
        'before' => [1, ['date', 'bool', 'int']],
        'before_or_equal' => [1, ['date', 'int']],
        'after' => [1, ['date', 'bool', 'int']],
        'after_or_equal' => [1, ['date', 'int']],
        'count' => [1, ['?int', '?int', '?int']],
        'distinct' => [0, ['?field', 'bool', 'bool']],
        'required_if' => [2, ['field', 'value']],
        'required_with' => [1, [], 'field'],
        'required_without' => [1, [], 'field'],
        'required_with_all' => [1, [], 'field'],
        'required_without_all' => [1, [], 'field'],
        'filled_fields' => [3, ['?int', '?int'], 'field'],
        'exactly_one' => [1, [], 'field'],
        'at_least_one' => [1, [], 'field'],
        'mutually_exclusive' => [1, [], 'field'],
        'required_keys' => [1, [], 'key'],
        'allowed_keys' => [0, [], 'key'],
        'prohibited_if' => [2, ['field', 'value']],
        'exclude_if' => [3, ['field', 'value', 'rule']],
        'when' => [3, ['field', 'value', 'rule', '?rule']],
        'password' => [0, []],
        'uploaded_file' => [0, []],
        'file_size' => [1, ['size', '?size']],
        'mime_type' => [1, [], 'mime'],
        'file' => [0, ['?size'], 'mime'],
        'exists' => [1, ['lookup', 'text']],
        'unique' => [1, ['lookup', 'text']],
    ];

    public static function normalize(string $name, array $arguments, bool $legacy = false): array
    {
        [$min, $types, $variadic] = array_pad(self::SIGNATURES[$name], 3, null);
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
