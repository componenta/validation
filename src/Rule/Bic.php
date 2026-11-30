<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** ISO 9362 BIC syntax only (8 or 11 uppercase ASCII characters). No directory or country membership check. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Bic implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.bic';
    public string $name { get => 'bic'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Z0-9]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?\z/', $value) === 1;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must have a valid BIC format.'];
    }
}
