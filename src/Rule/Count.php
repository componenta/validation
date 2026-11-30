<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;

use Countable;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Count rule: array/countable must have element count within bounds.
 *
 * Examples:
 *   new Count(min: 1)                   // at least 1 element
 *   new Count(max: 10)                  // at most 10 elements
 *   new Count(min: 1, max: 10)          // 1-10 elements
 *   new Count(exact: 3)                 // exactly 3 elements
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Count implements RuleInterface
{
    public const string NOT_COUNTABLE_MESSAGE_ID = 'validation.count.not_countable';
    public const string TOO_FEW_MESSAGE_ID = 'validation.count.too_few';
    public const string TOO_MANY_MESSAGE_ID = 'validation.count.too_many';
    public const string OUT_OF_RANGE_MESSAGE_ID = 'validation.count.out_of_range';
    public const string EXACT_MESSAGE_ID = 'validation.count.exact';

    private readonly ?int $min;
    private readonly ?int $max;

    public string $name {
        get => 'count';
    }

    /**
     * @param int|null $min Minimum count
     * @param int|null $max Maximum count
     * @param int|null $exact Exact count (shorthand for min=max)
     */
    public function __construct(
        ?int $min = null,
        ?int $max = null,
        ?int $exact = null,
    ) {
        if (($min !== null && $min < 0) || ($max !== null && $max < 0) || ($exact !== null && $exact < 0)) {
            throw new \InvalidArgumentException('Bounds must be nonnegative.');
        }
        if ($exact !== null && ($min !== null || $max !== null)) {
            throw new \InvalidArgumentException('An exact bound cannot be combined with min or max.');
        }
        if ($min !== null && $max !== null && $min > $max) {
            throw new \InvalidArgumentException('Minimum bound exceeds maximum.');
        }

        if ($exact !== null) {
            $this->min = $exact;
            $this->max = $exact;
        } else {
            if ($min === null && $max === null) {
                throw new \InvalidArgumentException('At least one of min, max, or exact must be specified');
            }
            $this->min = $min;
            $this->max = $max;
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $count = self::readCount($value);
        return $count !== null && $this->boundFailure($count) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $count = self::readCount($field->value);
        if ($count === null) {
            return new Violations(new Violation($field->path, self::NOT_COUNTABLE_MESSAGE_ID, [
                'type' => get_debug_type($field->value),
            ]));
        }

        $id = $this->boundFailure($count);
        if ($id === null) {
            return true;
        }

        return new Violations(new Violation($field->path, $id, match ($id) {
            self::EXACT_MESSAGE_ID => ['expected' => $this->min, 'actual' => $count],
            self::OUT_OF_RANGE_MESSAGE_ID => ['min' => $this->min, 'max' => $this->max, 'actual' => $count],
            self::TOO_FEW_MESSAGE_ID => ['min' => $this->min, 'actual' => $count],
            self::TOO_MANY_MESSAGE_ID => ['max' => $this->max, 'actual' => $count],
        }));
    }

    /** @throws \UnexpectedValueException If a Countable reports an impossible negative cardinality. */
    private static function readCount(#[\SensitiveParameter] mixed $value): ?int
    {
        if (!is_array($value) && !$value instanceof Countable) {
            return null;
        }
        $count = count($value);
        if ($count < 0) {
            throw new \UnexpectedValueException('Countable returned a negative count.');
        }
        return $count;
    }

    private function boundFailure(int $count): ?string
    {
        $tooFew = $this->min !== null && $count < $this->min;
        $tooMany = $this->max !== null && $count > $this->max;
        if (!$tooFew && !$tooMany) {
            return null;
        }
        if ($this->min !== null && $this->max !== null) {
            return $this->min === $this->max ? self::EXACT_MESSAGE_ID : self::OUT_OF_RANGE_MESSAGE_ID;
        }
        return $tooFew ? self::TOO_FEW_MESSAGE_ID : self::TOO_MANY_MESSAGE_ID;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_COUNTABLE_MESSAGE_ID => 'Value must be an array or countable, :type given.',
            self::TOO_FEW_MESSAGE_ID => 'Must have at least :min items.',
            self::TOO_MANY_MESSAGE_ID => 'Must have at most :max items.',
            self::OUT_OF_RANGE_MESSAGE_ID => 'Must have between :min and :max items.',
            self::EXACT_MESSAGE_ID => 'Must have exactly :expected items.',
        ];
    }
}
