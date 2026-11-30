<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use DateTimeZone;

/** An IANA timezone identifier known to PHP, including supported historical aliases. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Timezone implements RuleInterface
{
    public const string INVALID_TIMEZONE_MESSAGE_ID = 'validation.timezone.invalid';

    public string $name {
        get => 'timezone';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        static $identifiers = null;
        $identifiers ??= array_fill_keys(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
        return isset($identifiers[$value]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_TIMEZONE_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_TIMEZONE_MESSAGE_ID => 'The value must be a valid timezone identifier.'];
    }
}
