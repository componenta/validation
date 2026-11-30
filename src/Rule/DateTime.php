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
use DateTimeZone;

/** Absolute instant: full date/time, native integer timestamp or DateTimeInterface. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class DateTime implements RuleInterface
{
    public const string INVALID_DATE_TIME_MESSAGE_ID = 'validation.date_time.invalid';

    public string $name {
        get => 'date_time';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->matches($value, (new Clock())->now()->getTimezone());
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this->matches($field->value, $context->now->getTimezone())
            ? true
            : new Violations(new Violation($field->path, self::INVALID_DATE_TIME_MESSAGE_ID));
    }

    private function matches(#[\SensitiveParameter] mixed $value, DateTimeZone $zone): bool
    {
        return (!is_string($value) || strlen($value) >= 19) && DateValues::absolute($value, $zone) !== null;
    }

    public static function getMessages(): array
    {
        return [self::INVALID_DATE_TIME_MESSAGE_ID => 'The value must be a valid absolute date and time.'];
    }
}
