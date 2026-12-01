<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;
use Componenta\Number\NumericComparator;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Numeric rule: value must be numeric.
 *
 * Uses Componenta Number's decimal-number contract for native integers,
 * finite floats and decimal/exponent strings. NAN and infinities are invalid.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Numeric implements RuleInterface
{
    public const string NOT_NUMERIC_MESSAGE_ID = 'validation.numeric.not_numeric';

    public string $name {
        get => 'numeric';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return NumericComparator::isNumeric($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_NUMERIC_MESSAGE_ID, [
            'type' => get_debug_type($value),
        ]);

        return new Violations(...$violations);
    }
}
