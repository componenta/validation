<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\ValuePresence;

/** Missing or empty field, using the same emptiness semantics as Required. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Prohibited implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.prohibited';
    public string $name { get => 'prohibited'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return !ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'This field must be absent or empty.'];
    }
}
