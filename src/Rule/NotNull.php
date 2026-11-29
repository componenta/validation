<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NotNull implements RuleInterface
{
    public const string NULL_MESSAGE_ID = 'validation.not_null';

    public string $name {
        get => 'not_null';
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return $field->present && $field->value !== null
            ? true
            : new RuleFailure(new Violation($field->path, self::NULL_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::NULL_MESSAGE_ID => 'This field must be present and not null.'];
    }
}
