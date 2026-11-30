<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** A valid UTF-8 string unchanged by Unicode lowercasing; uncased characters are allowed. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Lowercase implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.lowercase';
    public string $name { get => 'lowercase'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8')
            && mb_strtolower($value, 'UTF-8') === $value;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be lowercase.'];
    }
}
