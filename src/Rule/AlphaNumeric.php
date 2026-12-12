<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\StringViolation;
use Componenta\Validation\RuleContext;

/**
 * AlphaNumeric rule: value must contain only letters and numbers.
 *
 * Supports Unicode when $ascii is false.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class AlphaNumeric implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.alpha_numeric.not_string';
    public const string INVALID_MESSAGE_ID = 'validation.alpha_numeric.invalid';

    public string $name {
        get => 'alpha_numeric';
    }

    /**
     * @param bool $ascii Only ASCII (a-zA-Z0-9), false for Unicode support
     */
    public function __construct(
        private readonly bool $ascii = false,
    ) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        if ($this->ascii) {
            return preg_match('/^[a-zA-Z0-9]+$/D', $value) === 1;
        }
        // Avoid one repeated regex group per code point: long valid inputs
        // must not exhaust PCRE's match budget merely because of their length.
        return preg_match('/\A[\p{L}\p{N}\p{M}]++\z/u', $value) === 1
            && preg_match('/(?<![\p{L}\p{M}])\p{M}/u', $value) === 0;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value)
            ? true
            : StringViolation::forField($field, self::NOT_STRING_MESSAGE_ID, self::INVALID_MESSAGE_ID);
    }
}
