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
 * Required rule: field must be present and not empty.
 *
 * Empty values: null, '', [], (whitespace-only strings)
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Required implements RuleInterface
{
    public const string REQUIRED_MESSAGE_ID = 'validation.required';

    public string $name {
        get => 'required';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::REQUIRED_MESSAGE_ID);

        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::REQUIRED_MESSAGE_ID => 'This field is required.',
        ];
    }
}
