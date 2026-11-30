<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Number\NumberParser;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** A finite native float, or a finite convertible number in non-strict mode. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsFloat implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.is_float.invalid';

    public string $name {
        get => 'float';
    }

    public function __construct(private readonly bool $strict = false) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->strict
            ? is_float($value) && is_finite($value)
            : NumberParser::tryParseFloat($value) !== null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must be a finite floating-point number.'];
    }
}
