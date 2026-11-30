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
        return $this->failure($value) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $failure = $this->failure($field->value);
        if ($failure === null) {
            return true;
        }
        if (is_string($failure)) {
            return new Violations(new Violation(
                $field->path,
                $failure,
                $failure === self::NOT_STRING_MESSAGE_ID ? ['type' => get_debug_type($field->value)] : [],
            ));
        }

        // Bounds are already known to have failed. Select diagnostics from
        // the configured shape, without measuring or comparing again.
        $id = match (true) {
            $this->min === null => self::TOO_LONG_MESSAGE_ID,
            $this->max === null => self::TOO_SHORT_MESSAGE_ID,
            $this->min === $this->max => self::EXACT_MESSAGE_ID,
            default => self::OUT_OF_RANGE_MESSAGE_ID,
        };
        return new Violations(new Violation($field->path, $id, match ($id) {
            self::EXACT_MESSAGE_ID => ['expected' => $this->min, 'actual' => $failure],
            self::OUT_OF_RANGE_MESSAGE_ID => ['min' => $this->min, 'max' => $this->max, 'actual' => $failure],
            self::TOO_SHORT_MESSAGE_ID => ['min' => $this->min, 'actual' => $failure],
            self::TOO_LONG_MESSAGE_ID => ['max' => $this->max, 'actual' => $failure],
        }));
    }

    /**
     * Null on success; a message ID on invalid input; the observed code-point
     * count on a bound failure. Only failures need diagnostic classification.
     *
     * @return int<0, max>|self::NOT_STRING_MESSAGE_ID|self::INVALID_ENCODING_MESSAGE_ID|null
     */
    private function failure(#[\SensitiveParameter] mixed $value): int|string|null
    {
        if (!is_string($value)) {
            return self::NOT_STRING_MESSAGE_ID;
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            return self::INVALID_ENCODING_MESSAGE_ID;
        }
        $length = mb_strlen($value, 'UTF-8');
        return ($this->min !== null && $length < $this->min)
            || ($this->max !== null && $length > $this->max)
            ? $length
            : null;
    }
}
