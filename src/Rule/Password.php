<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Stdlib\PasswordCompositionValidator;
use Componenta\Stdlib\PasswordCompositionViolation;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use SensitiveParameter;

/**
 * Compatibility rule for existing password composition requirements.
 * For new credentials, prefer the PasswordPolicy rule with an explicit blocklist.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Password implements RuleInterface
{
    public const int REQUIRE_UPPER = PasswordCompositionValidator::REQUIRE_UPPER;
    public const int REQUIRE_LOWER = PasswordCompositionValidator::REQUIRE_LOWER;
    public const int REQUIRE_DIGIT = PasswordCompositionValidator::REQUIRE_DIGIT;
    public const int REQUIRE_SPECIAL = PasswordCompositionValidator::REQUIRE_SPECIAL;

    public const string NOT_STRING_MESSAGE_ID = 'validation.password.not_string';
    public const string TOO_SHORT_MESSAGE_ID = 'validation.password.too_short';
    public const string MISSING_UPPER_MESSAGE_ID = 'validation.password.missing_upper';
    public const string MISSING_LOWER_MESSAGE_ID = 'validation.password.missing_lower';
    public const string MISSING_DIGIT_MESSAGE_ID = 'validation.password.missing_digit';
    public const string MISSING_SPECIAL_MESSAGE_ID = 'validation.password.missing_special';
    public const string NOT_CONFIRMED_MESSAGE_ID = 'validation.password.not_confirmed';

    private readonly PasswordCompositionValidator $validator;

    public function __construct(
        private readonly int $min = 8,
        int $flags = self::REQUIRE_UPPER | self::REQUIRE_LOWER | self::REQUIRE_DIGIT | self::REQUIRE_SPECIAL,
        private readonly ?string $confirmationField = null,
    ) {
        $this->validator = new PasswordCompositionValidator($min, $flags);
    }

    public string $name {
        get => 'password';
    }

    /** Checks the value only; confirmation requires the validation context. */
    public function __invoke(#[SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && $this->validator->validate($value) === [];
    }

    public function validate(
        #[SensitiveParameter] mixed $value,
        ContextInterface $context,
    ): true|ErrorMessageCollectorInterface {
        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, $this->name);

        if (!is_string($value)) {
            $collector->add($path, new ErrorMessage($context, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));

            return $collector;
        }

        foreach ($this->validator->validate($value) as $violation) {
            $messageId = match ($violation) {
                PasswordCompositionViolation::TooShort => self::TOO_SHORT_MESSAGE_ID,
                PasswordCompositionViolation::MissingUpper => self::MISSING_UPPER_MESSAGE_ID,
                PasswordCompositionViolation::MissingLower => self::MISSING_LOWER_MESSAGE_ID,
                PasswordCompositionViolation::MissingDigit => self::MISSING_DIGIT_MESSAGE_ID,
                PasswordCompositionViolation::MissingSpecial => self::MISSING_SPECIAL_MESSAGE_ID,
            };
            $placeholders = $violation === PasswordCompositionViolation::TooShort ? ['min' => $this->min] : [];
            $collector->add($path, new ErrorMessage($context, $messageId, $placeholders));
        }

        if ($this->confirmationField !== null) {
            $data = (array) $context->getAttribute(ContextInterface::VALIDATION_DATA_ATTRIBUTE, []);
            $confirmation = $data[$this->confirmationField] ?? null;

            if ($value !== $confirmation) {
                $collector->add($path, new ErrorMessage($context, self::NOT_CONFIRMED_MESSAGE_ID, [
                    'confirmation' => $this->confirmationField,
                ]));
            }
        }

        return $collector->isEmpty() ? true : $collector;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Password must be a string, :type given.',
            self::TOO_SHORT_MESSAGE_ID => 'Password must be at least :min characters long.',
            self::MISSING_UPPER_MESSAGE_ID => 'Password must contain at least one uppercase letter.',
            self::MISSING_LOWER_MESSAGE_ID => 'Password must contain at least one lowercase letter.',
            self::MISSING_DIGIT_MESSAGE_ID => 'Password must contain at least one digit.',
            self::MISSING_SPECIAL_MESSAGE_ID => 'Password must contain at least one special character.',
            self::NOT_CONFIRMED_MESSAGE_ID => 'Password confirmation does not match.',
        ];
    }
}
