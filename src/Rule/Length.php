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
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return false;
        }

        $length = mb_strlen($value, 'UTF-8');

        if ($this->min !== null && $length < $this->min) {
            return false;
        }
        if ($this->max !== null && $length > $this->max) {
            return false;
        }

        return true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_string($value)) {
            $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new Violations(...$violations);
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            return new Violations(new Violation($path, self::INVALID_ENCODING_MESSAGE_ID));
        }
        $length = mb_strlen($value, 'UTF-8');
        $tooShort = $this->min !== null && $length < $this->min;
        $tooLong = $this->max !== null && $length > $this->max;

        if ($tooShort || $tooLong) {
            // Exact length case
            if ($this->min !== null && $this->max !== null && $this->min === $this->max) {
                $violations[] = new Violation($path, self::EXACT_MESSAGE_ID, [
                    'expected' => $this->min,
                    'actual' => $length,
                ]);
            } elseif ($this->min !== null && $this->max !== null) {
                $violations[] = new Violation($path, self::OUT_OF_RANGE_MESSAGE_ID, [
                    'min' => $this->min,
                    'max' => $this->max,
                    'actual' => $length,
                ]);
            } elseif ($tooShort) {
                $violations[] = new Violation($path, self::TOO_SHORT_MESSAGE_ID, [
                    'min' => $this->min,
                    'actual' => $length,
                ]);
            } else {
                $violations[] = new Violation($path, self::TOO_LONG_MESSAGE_ID, [
                    'max' => $this->max,
                    'actual' => $length,
                ]);
            }
            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::INVALID_ENCODING_MESSAGE_ID => 'The value must be valid UTF-8.',
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::TOO_SHORT_MESSAGE_ID => 'Must be at least :min characters long.',
            self::TOO_LONG_MESSAGE_ID => 'Must be at most :max characters long.',
            self::OUT_OF_RANGE_MESSAGE_ID => 'Length must be between :min and :max characters.',
            self::EXACT_MESSAGE_ID => 'Must be exactly :expected characters long.',
        ];
    }
}
