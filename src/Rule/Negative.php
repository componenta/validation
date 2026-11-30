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
 * Negative rule: value must be a negative number.
 *
 * By default, zero is not considered negative.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Negative implements RuleInterface
{
    public const string NOT_NUMERIC_MESSAGE_ID = 'validation.negative.not_numeric';
    public const string NOT_NEGATIVE_MESSAGE_ID = 'validation.negative.not_negative';

    public string $name {
        get => 'negative';
    }

    /**
     * @param bool $allowZero Allow zero as a valid value
     */
    public function __construct(
        private readonly bool $allowZero = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        $order = NumericComparator::tryCompareDecimal($value, 0);
        return $order !== null && ($this->allowZero ? $order <= 0 : $order < 0);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        $order = NumericComparator::tryCompareDecimal($value, 0);
        if ($order === null) {
            $violations[] = new Violation($path, self::NOT_NUMERIC_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new Violations(...$violations);
        }

        $isValid = $this->allowZero ? $order <= 0 : $order < 0;

        if (!$isValid) {
            $violations[] = new Violation($path, self::NOT_NEGATIVE_MESSAGE_ID, [
                'allow_zero' => $this->allowZero ? 'yes' : 'no',
            ]);
            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_NUMERIC_MESSAGE_ID => 'Value must be numeric, :type given.',
            self::NOT_NEGATIVE_MESSAGE_ID => 'The value must be negative.',
        ];
    }
}
