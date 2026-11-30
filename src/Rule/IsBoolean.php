<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * IsBoolean rule: value must be a boolean.
 *
 * Accepted values:
 * - true / false
 * - 1 / 0
 * - "1" / "0"
 * - "true" / "false"
 *
 * With strict mode only PHP bool type is accepted.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsBoolean implements RuleInterface
{
    public const string NOT_BOOLEAN_MESSAGE_ID = 'validation.is_boolean.not_boolean';

    public string $name {
        get => 'is_boolean';
    }

    /**
     * @param bool $strict Only accept PHP bool type
     */
    public function __construct(
        private readonly bool $strict = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        if ($this->strict) {
            return is_bool($value);
        }

        if (is_bool($value)) {
            return true;
        }

        if ($value === 1 || $value === 0) {
            return true;
        }

        if (is_string($value)) {
            return in_array(
                strtolower($value),
                ['1', '0', 'true', 'false'],
                true,
            );
        }

        return false;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_BOOLEAN_MESSAGE_ID, [
            'type' => get_debug_type($value),
        ]);

        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_BOOLEAN_MESSAGE_ID => 'The value must be a boolean.',
        ];
    }
}
