<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * AlphaDash rule: value must contain only letters, numbers, dashes and underscores.
 *
 * Useful for slugs, usernames, identifiers.
 * Supports Unicode when $ascii is false.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class AlphaDash implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.alpha_dash.not_string';
    public const string INVALID_MESSAGE_ID = 'validation.alpha_dash.invalid';

    public string $name {
        get => 'alpha_dash';
    }

    /**
     * @param bool $ascii Only ASCII (a-zA-Z0-9-_), false for Unicode support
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
            return preg_match('/^[a-zA-Z0-9_-]+$/D', $value) === 1;
        }
        // Avoid one repeated regex group per code point: long valid inputs
        // must not exhaust PCRE's match budget merely because of their length.
        return preg_match('/\A[\p{L}\p{N}\p{M}_-]++\z/u', $value) === 1
            && preg_match('/(?<![\p{L}\p{M}])\p{M}/u', $value) === 0;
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

        if (!$this($value)) {
            $violations[] = new Violation($path, self::INVALID_MESSAGE_ID);
            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_MESSAGE_ID => 'The value may only contain letters, numbers, dashes and underscores.',
        ];
    }
}
