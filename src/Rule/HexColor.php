<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** CSS Color 4 hexadecimal color notation: #RGB, #RGBA, #RRGGBB or #RRGGBBAA. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class HexColor implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.hex_color';
    public string $name { get => 'hex_color'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && in_array(strlen($value), [4, 5, 7, 9], true)
            && $value[0] === '#'
            && strspn($value, '0123456789abcdefABCDEF', 1) === strlen($value) - 1;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a valid CSS hexadecimal color.'];
    }
}
