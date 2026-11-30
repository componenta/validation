<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** An ASCII digit string with an exact or inclusive length; leading zeros are preserved. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Digits implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.digits.invalid';

    public string $name {
        get => 'digits';
    }

    private readonly int $max;

    public function __construct(private readonly int $min, ?int $max = null)
    {
        $this->max = $max ?? $min;
        if ($min < 1 || $this->max < $min) {
            throw new \InvalidArgumentException('Digit bounds must be positive and ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $length = strlen($value);
        return $length >= $this->min && $length <= $this->max
            && strspn($value, '0123456789') === $length;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must contain only ASCII digits and meet the configured length.'];
    }
}
