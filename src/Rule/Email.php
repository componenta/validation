<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Stdlib\EmailValidator;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Validates that a value is a valid email address.
 *
 * Delegates raw email syntax validation to componenta/email without normalization.
 *
 * Message IDs:
 * - Email::NOT_STRING_MESSAGE_ID - when the value is not a string.
 * - Email::INVALID_EMAIL_MESSAGE_ID - when the value is not a valid email.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Email implements RuleInterface
{
    /**
     * Message ID when the value is not a string.
     */
    public const string NOT_STRING_MESSAGE_ID = 'validation.email.not_string';

    /**
     * Message ID when the value is not a valid email.
     */
    public const string INVALID_EMAIL_MESSAGE_ID = 'validation.email.invalid';

    /**
     * Rule name (used in context and collectors).
     */
    public string $name {
        get => 'email';
    }

    /**
     * Validates the given value as an email.
     *
     * Can be used as a callable: `($rule)($value)`.
     */
    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && EmailValidator::isValid($value);
    }

    /**
     * Validates the value within a context.
     *
     * Returns `true` if valid, otherwise an Violations
     * containing validation errors.
     *
     * @param mixed $value The value to validate
     * @param RuleContext $context Validation context
     *
     * @return true|Violations
     */
    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        // Check that value is a string
        if (!is_string($value)) {
            $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID,
                ['type' => get_debug_type($value)],
            );

            return new Violations(...$violations);
        }

        // Check email format
        if (!EmailValidator::isValid($value)) {
            $violations[] = new Violation($path, self::INVALID_EMAIL_MESSAGE_ID,
            );

            return new Violations(...$violations);
        }

        return true;
    }

    /**
     * Returns default English message templates for this rule.
     *
     * @return array<string, string> Message ID => Template
     */
    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Email must be a string, :type given.',
            self::INVALID_EMAIL_MESSAGE_ID => 'Email address is not valid.',
        ];
    }
}
