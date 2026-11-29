<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Stdlib\PasswordViolation;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use SensitiveParameter;

/** Adapts an explicitly configured modern password policy without changing the password. */
final class Password implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.password.not_string';

    public const string TOO_SHORT_MESSAGE_ID = 'validation.password.too_short';
    public const string TOO_LONG_MESSAGE_ID = 'validation.password.too_long';
    public const string TOO_MANY_BYTES_MESSAGE_ID = 'validation.password.too_many_bytes';
    public const string INVALID_ENCODING_MESSAGE_ID = 'validation.password.invalid_encoding';
    public const string CONTAINS_NULL_BYTE_MESSAGE_ID = 'validation.password.contains_null_byte';
    public const string BLOCKLISTED_MESSAGE_ID = 'validation.password.blocklisted';
    public const string INSUFFICIENT_STRENGTH_MESSAGE_ID = 'validation.password.insufficient_strength';

    public string $name {
        get => 'password';
    }

    public function __construct(private readonly PasswordValidatorInterface $validator) {}

    public function __invoke(#[SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && $this->validator->validate($value)->isValid();
    }

    public function validate(
        #[SensitiveParameter] mixed $value,
        ContextInterface $context,
    ): true|ErrorMessageCollectorInterface {
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, $this->name);

        if (!is_string($value)) {
            $collector = new ErrorMessageCollector();
            $collector->add($path, new ErrorMessage($context, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));

            return $collector;
        }

        // No other form values are forwarded implicitly to the password validator.
        // Provider failures propagate; they are not mistaken for invalid input or success.
        $result = $this->validator->validate($value);
        if ($result->isValid()) {
            return true;
        }

        $collector = new ErrorMessageCollector();
        foreach ($result->violations as $violation) {
            $collector->add($path, new ErrorMessage($context, self::messageId($violation)));
        }

        return $collector;
    }

    private static function messageId(PasswordViolation $violation): string
    {
        return match ($violation) {
            PasswordViolation::TooShort => self::TOO_SHORT_MESSAGE_ID,
            PasswordViolation::TooLong => self::TOO_LONG_MESSAGE_ID,
            PasswordViolation::TooManyBytes => self::TOO_MANY_BYTES_MESSAGE_ID,
            PasswordViolation::InvalidEncoding => self::INVALID_ENCODING_MESSAGE_ID,
            PasswordViolation::ContainsNullByte => self::CONTAINS_NULL_BYTE_MESSAGE_ID,
            PasswordViolation::Blocklisted => self::BLOCKLISTED_MESSAGE_ID,
            PasswordViolation::InsufficientStrength => self::INSUFFICIENT_STRENGTH_MESSAGE_ID,
        };
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Password must be a string, :type given.',
            self::TOO_SHORT_MESSAGE_ID => 'Password is too short.',
            self::TOO_LONG_MESSAGE_ID => 'Password is too long.',
            self::TOO_MANY_BYTES_MESSAGE_ID => 'Password exceeds the allowed byte length.',
            self::INVALID_ENCODING_MESSAGE_ID => 'Password must be valid UTF-8.',
            self::CONTAINS_NULL_BYTE_MESSAGE_ID => 'Password must not contain a null byte.',
            self::BLOCKLISTED_MESSAGE_ID => 'Choose a password that is not common, expected or compromised.',
            self::INSUFFICIENT_STRENGTH_MESSAGE_ID => 'Password is not strong enough.',
        ];
    }
}
