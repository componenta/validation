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
final class PasswordPolicy implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = Password::NOT_STRING_MESSAGE_ID;

    public string $name {
        get => 'password_policy';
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
        return 'validation.password_policy.' . $violation->value;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Password must be a string, :type given.',
            'validation.password_policy.too_short' => 'Password is too short.',
            'validation.password_policy.too_long' => 'Password is too long.',
            'validation.password_policy.too_many_bytes' => 'Password exceeds the allowed byte length.',
            'validation.password_policy.invalid_encoding' => 'Password must be valid UTF-8.',
            'validation.password_policy.contains_null_byte' => 'Password must not contain a null byte.',
            'validation.password_policy.blocklisted' => 'Choose a password that is not common, expected or compromised.',
            'validation.password_policy.insufficient_strength' => 'Password is not strong enough.',
        ];
    }
}
