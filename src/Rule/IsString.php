<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * IsString rule: value must be a string.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsString implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.is_string.not_string';

    public string $name {
        get => 'is_string';
    }

    public function __invoke(mixed $value): bool
    {
        return is_string($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID, [
            'type' => get_debug_type($value),
        ]);

        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'The value must be a string, :type given.',
        ];
    }
}
