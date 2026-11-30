<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Clock\Clock;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\DateValues;
use Componenta\Validation\RuleContext;

/** A valid absolute date or date/time, optionally a relative expression. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Date implements RuleInterface
{
    public const string INVALID_DATE_MESSAGE_ID = 'validation.date.invalid';

    public string $name {
        get => 'date';
    }

    public function __construct(private readonly bool $allowRelative = true) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return DateValues::parse($value, (new Clock())->now(), $this->allowRelative, timestamps: false) !== null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return DateValues::parse($field->value, $context->now, $this->allowRelative, timestamps: false) !== null
            ? true
            : new Violations(new Violation($field->path, self::INVALID_DATE_MESSAGE_ID, ['type' => get_debug_type($field->value)]));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_DATE_MESSAGE_ID => 'The value must be a valid date.'];
    }
}
