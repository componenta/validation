<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Present implements RuleInterface
{
    public const string PRESENT_MESSAGE_ID = 'validation.present';

    public string $name {
        get => 'present';
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $field->present
            ? true
            : new Violations(new Violation($field->path, self::PRESENT_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::PRESENT_MESSAGE_ID => 'This field must be present.'];
    }
}
