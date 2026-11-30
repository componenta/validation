<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Clock\Clock;
use Componenta\Number\NumericComparator;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\DateValues;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\RuleContext;
use DateTimeImmutable;

/** Compares finite decimal numbers or two dates, never a mixture of both. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class GreaterThan implements RuleInterface
{
    public const string NOT_COMPARABLE_MESSAGE_ID = 'validation.greater_than.not_comparable';
    public const string NOT_GREATER_MESSAGE_ID = 'validation.greater_than.not_greater';
    public const string NOT_GREATER_OR_EQUAL_MESSAGE_ID = 'validation.greater_than.not_greater_or_equal';

    public string $name {
        get => 'greater_than';
    }

    public function __construct(
        private readonly string $otherField,
        private readonly bool $orEqual = false,
    ) {
        if ($otherField === '') {
            throw new \InvalidArgumentException('A comparison field reference is required.');
        }
        PathSyntax::parse($otherField, true);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $other = null): bool
    {
        $order = $this->compare($value, $other, (new Clock())->now());
        return $order !== null && ($this->orEqual ? $order >= 0 : $order > 0);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $order = $this->compare($field->value, $context->resolve($this->otherField, $field->path)->value, $context->now);
        if ($order === null) {
            return new Violations(new Violation($field->path, self::NOT_COMPARABLE_MESSAGE_ID, ['other' => $this->otherField]));
        }
        return ($this->orEqual ? $order >= 0 : $order > 0)
            ? true
            : new Violations(new Violation($field->path, $this->orEqual ? self::NOT_GREATER_OR_EQUAL_MESSAGE_ID : self::NOT_GREATER_MESSAGE_ID, ['other' => $this->otherField]));
    }

    private function compare(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $other, DateTimeImmutable $now): ?int
    {
        $numeric = NumericComparator::tryCompareDecimal($value, $other);
        if ($numeric !== null) {
            return $numeric;
        }
        $left = DateValues::parse($value, $now, timestamps: false);
        $right = DateValues::parse($other, $now, timestamps: false);
        return $left !== null && $right !== null ? $left <=> $right : null;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_COMPARABLE_MESSAGE_ID => 'Cannot compare values with :other.',
            self::NOT_GREATER_MESSAGE_ID => 'The value must be greater than :other.',
            self::NOT_GREATER_OR_EQUAL_MESSAGE_ID => 'The value must be greater than or equal to :other.',
        ];
    }
}
