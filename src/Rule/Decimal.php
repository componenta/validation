<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** A decimal lexeme (or native integer) with an exact or inclusive fractional-digit count; no exponent or float coercion. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Decimal implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.decimal.invalid';

    public string $name {
        get => 'decimal';
    }

    private readonly int $max;

    public function __construct(private readonly int $min, ?int $max = null)
    {
        $this->max = $max ?? $min;
        if ($min < 0 || $this->max < $min) {
            throw new \InvalidArgumentException('Decimal-place bounds must be nonnegative and ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (is_int($value)) {
            return $this->min === 0;
        }
        if (!is_string($value) || $value === '') {
            return false;
        }
        $start = ($value[0] === '-' || $value[0] === '+') ? 1 : 0;
        $length = strlen($value);
        $whole = strspn($value, '0123456789', $start);
        if ($whole === 0) {
            return false;
        }
        $dot = $start + $whole;
        if ($dot === $length) {
            return $this->min === 0;
        }
        if ($value[$dot] !== '.' || $dot + 1 === $length) {
            return false;
        }
        $fraction = $length - $dot - 1;
        return $fraction >= $this->min && $fraction <= $this->max
            && strspn($value, '0123456789', $dot + 1) === $fraction;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must have the configured number of decimal places.'];
    }
}
