<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\ValuePresence;
use Componenta\Validation\Error\Violation;

/**
 * Filled rule: if present, the field must not be empty.
 *
 * Unlike Required, this rule passes if the field is missing entirely.
 * But if present, it must have a non-empty value.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Filled implements RuleInterface
{
    public const string FILLED_MESSAGE_ID = 'validation.filled';

    public string $name {
        get => 'filled';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if (!$field->present || $this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::FILLED_MESSAGE_ID);
        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::FILLED_MESSAGE_ID => 'This field must not be empty when present.',
        ];
    }
}
