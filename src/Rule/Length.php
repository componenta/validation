<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Length rule: string length must be within bounds.
 *
 * Counts Unicode code points in valid UTF-8, independently of mb_internal_encoding().
 *
 * Examples:
 *   new Length(min: 8)                  // >= 8 chars
 *   new Length(max: 255)                // <= 255 chars
 *   new Length(min: 8, max: 255)        // 8-255 chars
 *   new Length(exact: 6)                // exactly 6 chars
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Length implements RuleInterface
{
    public const string INVALID_ENCODING_MESSAGE_ID = 'validation.length.invalid_encoding';
    public const string NOT_STRING_MESSAGE_ID = 'validation.length.not_string';
    public const string TOO_SHORT_MESSAGE_ID = 'validation.length.too_short';
    public const string TOO_LONG_MESSAGE_ID = 'validation.length.too_long';
    public const string OUT_OF_RANGE_MESSAGE_ID = 'validation.length.out_of_range';
    public const string EXACT_MESSAGE_ID = 'validation.length.exact';

    private readonly ?int $min;
    private readonly ?int $max;

    public string $name {
        get => 'length';
    }

    /**
     * @param int|null $min Minimum length
     * @param int|null $max Maximum length
     * @param int|null $exact Exact length (shorthand for min=max)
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
        $length = self::observe($value);
        return is_int($length) && $this->boundFailure($length) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $length = self::observe($field->value);
        if (!is_int($length)) {
            return new Violations(new Violation(
                $field->path,
                $length,
                $length === self::NOT_STRING_MESSAGE_ID ? ['type' => get_debug_type($field->value)] : [],
            ));
        }

        $id = $this->boundFailure($length);
        if ($id === null) {
            return true;
        }

        return new Violations(new Violation($field->path, $id, match ($id) {
            self::EXACT_MESSAGE_ID => ['expected' => $this->min, 'actual' => $length],
            self::OUT_OF_RANGE_MESSAGE_ID => ['min' => $this->min, 'max' => $this->max, 'actual' => $length],
            self::TOO_SHORT_MESSAGE_ID => ['min' => $this->min, 'actual' => $length],
            self::TOO_LONG_MESSAGE_ID => ['max' => $this->max, 'actual' => $length],
        }));
    }

    /** @return int<0, max>|self::NOT_STRING_MESSAGE_ID|self::INVALID_ENCODING_MESSAGE_ID */
    private static function observe(#[\SensitiveParameter] mixed $value): int|string
    {
        if (!is_string($value)) {
            return self::NOT_STRING_MESSAGE_ID;
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            return self::INVALID_ENCODING_MESSAGE_ID;
        }
        return mb_strlen($value, 'UTF-8');
    }

    /** @return self::EXACT_MESSAGE_ID|self::OUT_OF_RANGE_MESSAGE_ID|self::TOO_SHORT_MESSAGE_ID|self::TOO_LONG_MESSAGE_ID|null */
    private function boundFailure(int $length): ?string
    {
        $tooShort = $this->min !== null && $length < $this->min;
        $tooLong = $this->max !== null && $length > $this->max;
        if (!$tooShort && !$tooLong) {
            return null;
        }
        if ($this->min !== null && $this->max !== null) {
            return $this->min === $this->max ? self::EXACT_MESSAGE_ID : self::OUT_OF_RANGE_MESSAGE_ID;
        }
        return $tooShort ? self::TOO_SHORT_MESSAGE_ID : self::TOO_LONG_MESSAGE_ID;
    }
}
