<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** An explicitly declined value; absence is not a decline. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Declined implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.declined';
    public string $name { get => 'declined'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $value === false || $value === 0
            || (is_string($value) && in_array(strtolower($value), ['0', 'false', 'off', 'no'], true));
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be declined.'];
    }
}
