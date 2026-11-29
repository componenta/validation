<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Alpha rule: value must contain only letters.
 *
 * Supports Unicode letters when $ascii is false.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Alpha implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.alpha.not_string';
    public const string INVALID_MESSAGE_ID = 'validation.alpha.invalid';

    public string $name {
        get => 'alpha';
    }

    /**
     * @param bool $ascii Only ASCII letters (a-zA-Z), false for Unicode support
     */
    public function __construct(
        private readonly bool $ascii = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $pattern = $this->ascii ? '/^[a-zA-Z]+$/D' : '/^[\p{L}]+$/uD';
        return preg_match($pattern, $value) === 1;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_string($value)) {
            $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new RuleFailure(...$violations);
        }

        $pattern = $this->ascii ? '/^[a-zA-Z]+$/D' : '/^[\p{L}]+$/uD';

        if (!preg_match($pattern, $value)) {
            $violations[] = new Violation($path, self::INVALID_MESSAGE_ID);
            return new RuleFailure(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_MESSAGE_ID => 'The value may only contain letters.',
        ];
    }
}
