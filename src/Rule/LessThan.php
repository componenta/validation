<?php

namespace Componenta\Validation\Rule;
use Attribute;
use Componenta\Number\NumericComparator;

use DateTimeInterface;
use DateTimeImmutable;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * LessThan rule: value must be less than another field's value.
 *
 * Supports numbers and dates.
 *
 * Example:
 *   new LessThan('max_price') // min_price must be < max_price
 *   new LessThan('end_date') // start_date must be < end_date
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class LessThan implements RuleInterface
{
    public const string NOT_COMPARABLE_MESSAGE_ID = 'validation.less_than.not_comparable';
    public const string NOT_LESS_MESSAGE_ID = 'validation.less_than.not_less';

    public string $name {
        get => 'less_than';
    }

    /**
     * @param string $otherField Field to compare with
     * @param bool $orEqual Also accept equal values (<=)
     */
    public function __construct(
        private readonly string $otherField,
        private readonly bool $orEqual = false,
    ) {}

    /**
     * Quick check if value is less than other.
     * Supports numbers and dates.
     */
    public function __invoke(mixed $value, mixed $other = null): bool
    {
        // Try date comparison first
        $valueDate = $this->toDateTime($value);
        $otherDate = $this->toDateTime($other);

        if ($valueDate !== null && $otherDate !== null) {
            return $this->orEqual ? $valueDate <= $otherDate : $valueDate < $otherDate;
        }

        // Numeric comparison
        $order = NumericComparator::tryCompare($value, $other);
        return $order !== null && ($this->orEqual ? $order <= 0 : $order < 0);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        $otherValue = $context->resolve($this->otherField, $field->path)->value;

        // Try date comparison first
        $valueDate = $this->toDateTime($value);
        $otherDate = $this->toDateTime($otherValue);

        if ($valueDate !== null && $otherDate !== null) {
            if ($this->orEqual ? $valueDate <= $otherDate : $valueDate < $otherDate) {
                return true;
            }

            $violations[] = new Violation($path, self::NOT_LESS_MESSAGE_ID, [
                'other' => $this->otherField,
                'or_equal' => $this->orEqual ? 'or equal to' : '',
            ]);
            return new RuleFailure(...$violations);
        }

        // Numeric comparison
        $order = NumericComparator::tryCompare($value, $otherValue);
        if ($order === null) {
            $violations[] = new Violation($path, self::NOT_COMPARABLE_MESSAGE_ID, [
                'other' => $this->otherField,
            ]);
            return new RuleFailure(...$violations);
        }

        if ($this->orEqual ? $order <= 0 : $order < 0) {
            return true;
        }

        $violations[] = new Violation($path, self::NOT_LESS_MESSAGE_ID, [
            'other' => $this->otherField,
            'or_equal' => $this->orEqual ? 'or equal to' : '',
        ]);

        return new RuleFailure(...$violations);
    }

    private function toDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_string($value) && !is_numeric($value)) {
            $timestamp = strtotime($value);
            if ($timestamp !== false) {
                return (new DateTimeImmutable())->setTimestamp($timestamp);
            }
        }

        return null;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_COMPARABLE_MESSAGE_ID => 'Cannot compare values with :other.',
            self::NOT_LESS_MESSAGE_ID => 'The value must be less than :or_equal :other.',
        ];
    }
}
