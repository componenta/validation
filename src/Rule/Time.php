<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** A local time of day, HH:MM or HH:MM:SS with an optional microsecond fraction. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Time implements RuleInterface
{
    public const string INVALID_TIME_MESSAGE_ID = 'validation.time.invalid';

    public string $name {
        get => 'time';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9](?:\.[0-9]{1,6})?)?\z/', $value) === 1;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_TIME_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_TIME_MESSAGE_ID => 'The value must be a valid time of day.'];
    }
}
