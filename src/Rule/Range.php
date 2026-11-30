<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Number\NumericComparator;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** Inclusive finite decimal range. Use DateRange for dates. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Range implements RuleInterface
{
    public const string NOT_NUMERIC_MESSAGE_ID = 'validation.range.not_numeric';
    public const string TOO_SMALL_MESSAGE_ID = 'validation.range.too_small';
    public const string TOO_LARGE_MESSAGE_ID = 'validation.range.too_large';
    public const string OUT_OF_RANGE_MESSAGE_ID = 'validation.range.out_of_range';

    public string $name {
        get => 'range';
    }

    public function __construct(
        private readonly int|float|string|null $min = null,
        private readonly int|float|string|null $max = null,
    ) {
        if ($min === null && $max === null) {
            throw new InvalidArgumentException('A range requires at least one bound.');
        }
        if (($min !== null && !NumericComparator::isNumeric($min))
            || ($max !== null && !NumericComparator::isNumeric($max))
            || ($min !== null && $max !== null && NumericComparator::compareDecimal($min, $max) > 0)) {
            throw new InvalidArgumentException('Numeric range bounds must be valid and ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->failure($value) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $id = $this->failure($field->value);
        return $id === null ? true : new Violations(new Violation($field->path, $id, match ($id) {
            self::NOT_NUMERIC_MESSAGE_ID => ['type' => get_debug_type($field->value)],
            self::TOO_SMALL_MESSAGE_ID => ['min' => $this->min],
            self::TOO_LARGE_MESSAGE_ID => ['max' => $this->max],
            default => ['min' => $this->min, 'max' => $this->max],
        }));
    }

    private function failure(#[\SensitiveParameter] mixed $value): ?string
    {
        if (!NumericComparator::isNumeric($value)) {
            return self::NOT_NUMERIC_MESSAGE_ID;
        }
        $small = $this->min !== null && NumericComparator::compareDecimal($value, $this->min) < 0;
        $large = $this->max !== null && NumericComparator::compareDecimal($value, $this->max) > 0;
        if (!$small && !$large) {
            return null;
        }
        return $this->min !== null && $this->max !== null ? self::OUT_OF_RANGE_MESSAGE_ID
            : ($small ? self::TOO_SMALL_MESSAGE_ID : self::TOO_LARGE_MESSAGE_ID);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_NUMERIC_MESSAGE_ID => 'Value must be numeric, :type given.',
            self::TOO_SMALL_MESSAGE_ID => 'The value must be at least :min.',
            self::TOO_LARGE_MESSAGE_ID => 'The value must be at most :max.',
            self::OUT_OF_RANGE_MESSAGE_ID => 'The value must be between :min and :max.',
        ];
    }
}
