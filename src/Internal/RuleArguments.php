<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Mime\MimeType;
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
     * @param list<mixed> $arguments
     * Minimum arity, fixed parameter types and optional variadic type.
     * A question mark admits null.
     */
    public static function assertValid(string $name, array $signature, array $arguments): void
    {
        [$min, $types] = $signature;
        $variadic = $signature[2] ?? null;
        $count = count($arguments);
        if ($count < $min || ($variadic === null && $count > count($types))) {
            throw new InvalidArgumentException('Invalid number of arguments for ' . $name . '.');
        }

        foreach ($arguments as $index => $value) {
            $type = $types[$index] ?? $variadic ?? throw new \LogicException('Missing registered argument type.');
            $nullable = str_starts_with($type, '?');
            $type = ltrim($type, '?');
            if ($nullable && $value === null) {
                continue;
            }

            $valid = match ($type) {
                'rule' => $value instanceof RuleInterface,
                'lookup' => $value instanceof RecordLookupInterface || (is_string($value) && $value !== ''),
                'bool' => is_bool($value),
                'int' => is_int($value),
                'key' => is_int($value) || is_string($value),
                'path' => is_string($value),
                'text', 'field' => is_string($value) && $value !== '',
                'mime' => $value instanceof MimeType || (is_string($value) && $value !== ''),
                'date' => (is_string($value) && $value !== '') || $value instanceof DateTimeInterface,
                'absolute_date' => is_int($value) || (is_string($value) && $value !== '') || $value instanceof DateTimeInterface,
                'number' => NumericComparator::isNumeric($value),
                'size' => is_int($value) || (is_string($value) && $value !== ''),
                'value' => $value === null || is_string($value) || is_int($value) || is_bool($value)
                    || (is_float($value) && is_finite($value)),
                default => throw new \LogicException('Unknown registered argument type: ' . $type),
            };

            if (!$valid) {
                throw new InvalidArgumentException('Invalid argument ' . ($index + 1) . ' for ' . $name . '.');
            }
            if ($type === 'field' && is_string($value)) {
                PathSyntax::assertReference($value);
            }
        }
    }
}
