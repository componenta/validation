<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Missing implements RuleInterface
{
    public const string MISSING_MESSAGE_ID = 'validation.missing';

    public string $name {
        get => 'missing';
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return !$field->present
            ? true
            : new Violations(new Violation($field->path, self::MISSING_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MISSING_MESSAGE_ID => 'This field must be absent.'];
    }
}
