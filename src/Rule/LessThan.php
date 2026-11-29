<?php

namespace Componenta\Validation\Rule;
use Attribute;
use Componenta\Number\NumericComparator;

use DateTimeInterface;
use DateTimeImmutable;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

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

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');

        $otherValue = FieldResolver::fromContext($context, $this->otherField)->value;

        // Try date comparison first
        $valueDate = $this->toDateTime($value);
        $otherDate = $this->toDateTime($otherValue);

        if ($valueDate !== null && $otherDate !== null) {
            if ($this->orEqual ? $valueDate <= $otherDate : $valueDate < $otherDate) {
                return true;
            }

            $collector->add($path, new ErrorMessage($context, self::NOT_LESS_MESSAGE_ID, [
                'other' => $this->otherField,
                'or_equal' => $this->orEqual ? 'or equal to' : '',
            ]));
            return $collector;
        }

        // Numeric comparison
        $order = NumericComparator::tryCompare($value, $otherValue);
        if ($order === null) {
            $collector->add($path, new ErrorMessage($context, self::NOT_COMPARABLE_MESSAGE_ID, [
                'other' => $this->otherField,
            ]));
            return $collector;
        }

        if ($this->orEqual ? $order <= 0 : $order < 0) {
            return true;
        }

        $collector->add($path, new ErrorMessage($context, self::NOT_LESS_MESSAGE_ID, [
            'other' => $this->otherField,
            'or_equal' => $this->orEqual ? 'or equal to' : '',
        ]));

        return $collector;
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
