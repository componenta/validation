<?php

namespace Componenta\Validation\Rule;
use Attribute;
use Componenta\Number\NumericComparator;
use Componenta\Number\NumericRange;

use DateTimeInterface;
use DateTimeImmutable;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/**
 * Range rule: numeric or date value must be within bounds.
 *
 * Supports:
 * - Numbers (int, float, numeric strings)
 * - Dates (DateTimeInterface, timestamp, date strings)
 *
 * Examples:
 *   new Range(min: 0)                    // >= 0
 *   new Range(max: 100)                  // <= 100
 *   new Range(min: 0, max: 100)          // 0-100
 *   new Range(min: '2024-01-01', max: '2024-12-31')  // date range
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Range implements RuleInterface
{
    public const string NOT_NUMERIC_MESSAGE_ID = 'validation.range.not_numeric';
    public const string TOO_SMALL_MESSAGE_ID = 'validation.range.too_small';
    public const string TOO_LARGE_MESSAGE_ID = 'validation.range.too_large';
    public const string OUT_OF_RANGE_MESSAGE_ID = 'validation.range.out_of_range';
    public const string INVALID_DATE_MESSAGE_ID = 'validation.range.invalid_date';

    private readonly bool $isDateRange;
    private readonly ?DateTimeImmutable $minDate;
    private readonly ?DateTimeImmutable $maxDate;
    private readonly ?NumericRange $numericRange;

    public string $name {
        get => 'range';
    }

    /**
     * @param int|float|string|DateTimeInterface|null $min Minimum value
     * @param int|float|string|DateTimeInterface|null $max Maximum value
     */
    public function __construct(
        private readonly int|float|string|DateTimeInterface|null $min = null,
        private readonly int|float|string|DateTimeInterface|null $max = null,
    ) {
        if ($this->min === null && $this->max === null) {
            throw new \InvalidArgumentException('At least one of min or max must be specified');
        }

        $this->isDateRange = $this->isDateValue($min) || $this->isDateValue($max);

        if ($this->isDateRange) {
            $this->minDate = $min !== null ? $this->toDateTime($min) : null;
            $this->maxDate = $max !== null ? $this->toDateTime($max) : null;
            if (($min !== null && $this->minDate === null) || ($max !== null && $this->maxDate === null)) {
                throw new \InvalidArgumentException('Date range bounds must be valid dates or Unix timestamps.');
            }
            if ($this->minDate !== null && $this->maxDate !== null && $this->minDate > $this->maxDate) {
                throw new \InvalidArgumentException('Date range bounds are reversed.');
            }
            $this->numericRange = null;
        } else {
            if (($min !== null && !self::isOrderedNumber($min)) || ($max !== null && !self::isOrderedNumber($max))) {
                throw new \InvalidArgumentException('Numeric range bounds must be valid numbers.');
            }
            $this->minDate = null;
            $this->maxDate = null;
            $this->numericRange = $min !== null && $max !== null ? new NumericRange($min, $max) : null;
        }
    }

    public function __invoke(mixed $value): bool
    {
        if ($this->isDateRange) {
            $dateValue = $this->toDateTime($value);
            if ($dateValue === null) {
                return false;
            }
            if ($this->minDate !== null && $dateValue < $this->minDate) {
                return false;
            }
            if ($this->maxDate !== null && $dateValue > $this->maxDate) {
                return false;
            }
            return true;
        }

        if ($this->numericRange !== null) {
            return $this->numericRange->contains($value);
        }
        return self::isOrderedNumber($value)
            && ($this->min === null || NumericComparator::compare($value, $this->min) >= 0)
            && ($this->max === null || NumericComparator::compare($value, $this->max) <= 0);
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');

        if ($this->isDateRange) {
            return $this->validateDate($value, $context, $collector, $path);
        }

        return $this->validateNumeric($value, $context, $collector, $path);
    }

    private function validateNumeric(
        mixed $value,
        ContextInterface $context,
        ErrorMessageCollector $collector,
        string $path
    ): true|ErrorMessageCollectorInterface {
        if (!self::isOrderedNumber($value)) {
            $collector->add($path, new ErrorMessage($context, self::NOT_NUMERIC_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));
            return $collector;
        }

        $tooSmall = $this->min !== null && NumericComparator::compare($value, $this->min) < 0;
        $tooLarge = $this->max !== null && NumericComparator::compare($value, $this->max) > 0;

        if ($tooSmall || $tooLarge) {
            if ($this->min !== null && $this->max !== null) {
                $collector->add($path, new ErrorMessage($context, self::OUT_OF_RANGE_MESSAGE_ID, [
                    'min' => $this->min,
                    'max' => $this->max,
                ]));
            } elseif ($tooSmall) {
                $collector->add($path, new ErrorMessage($context, self::TOO_SMALL_MESSAGE_ID, [
                    'min' => $this->min,
                ]));
            } else {
                $collector->add($path, new ErrorMessage($context, self::TOO_LARGE_MESSAGE_ID, [
                    'max' => $this->max,
                ]));
            }
            return $collector;
        }

        return true;
    }

    private function validateDate(
        mixed $value,
        ContextInterface $context,
        ErrorMessageCollector $collector,
        string $path
    ): true|ErrorMessageCollectorInterface {
        $dateValue = $this->toDateTime($value);

        if ($dateValue === null) {
            $collector->add($path, new ErrorMessage($context, self::INVALID_DATE_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));
            return $collector;
        }

        $tooSmall = $this->minDate !== null && $dateValue < $this->minDate;
        $tooLarge = $this->maxDate !== null && $dateValue > $this->maxDate;

        if ($tooSmall || $tooLarge) {
            if ($this->minDate !== null && $this->maxDate !== null) {
                $collector->add($path, new ErrorMessage($context, self::OUT_OF_RANGE_MESSAGE_ID, [
                    'min' => $this->formatDate($this->minDate),
                    'max' => $this->formatDate($this->maxDate),
                ]));
            } elseif ($tooSmall) {
                $collector->add($path, new ErrorMessage($context, self::TOO_SMALL_MESSAGE_ID, [
                    'min' => $this->formatDate($this->minDate),
                ]));
            } else {
                $collector->add($path, new ErrorMessage($context, self::TOO_LARGE_MESSAGE_ID, [
                    'max' => $this->formatDate($this->maxDate),
                ]));
            }
            return $collector;
        }

        return true;
    }

    /** @phpstan-assert-if-true int|float|numeric-string $value */
    private static function isOrderedNumber(mixed $value): bool
    {
        return NumericComparator::isNumeric($value);
    }

    private function isDateValue(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }
        if ($value instanceof DateTimeInterface) {
            return true;
        }
        if (is_string($value) && !is_numeric($value)) {
            return strtotime($value) !== false;
        }
        return false;
    }

    private function toDateTime(mixed $value): ?DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }
        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        if (is_int($value)) {
            return (new DateTimeImmutable())->setTimestamp($value);
        }
        if (is_string($value) && !is_numeric($value)) {
            $timestamp = strtotime($value);
            if ($timestamp !== false) {
                return (new DateTimeImmutable())->setTimestamp($timestamp);
            }
        }
        return null;
    }

    private function formatDate(?DateTimeImmutable $date): string
    {
        return $date?->format('Y-m-d H:i:s') ?? 'null';
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_NUMERIC_MESSAGE_ID => 'Value must be numeric, :type given.',
            self::TOO_SMALL_MESSAGE_ID => 'The value must be at least :min.',
            self::TOO_LARGE_MESSAGE_ID => 'The value must be at most :max.',
            self::OUT_OF_RANGE_MESSAGE_ID => 'The value must be between :min and :max.',
            self::INVALID_DATE_MESSAGE_ID => 'The value must be a valid date.',
        ];
    }
}
