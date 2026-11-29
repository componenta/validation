<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Regex rule: value must match a regular expression.
 *
 * Example:
 *   new Regex('/^[A-Z]{2}\d{4}$/')
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Regex implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.regex.not_string';
    public const string NO_MATCH_MESSAGE_ID = 'validation.regex.no_match';

    public string $name {
        get => 'regex';
    }

    /**
     * @param string $pattern PCRE pattern with delimiters
     * @param string|null $message Custom error message
     */
    public function __construct(
        private readonly string $pattern,
        private readonly ?string $message = null,
    ) {
        if (@preg_match($pattern, '') === false) {
            throw new \InvalidArgumentException('Invalid regular expression.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && $this->matches($value);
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

        if (!$this->matches($value)) {
            $violations[] = new Violation($path, self::NO_MATCH_MESSAGE_ID, [
                'pattern' => $this->pattern,
                'message' => $this->message,
            ]);
            return new RuleFailure(...$violations);
        }

        return true;
    }

    private function matches(#[\SensitiveParameter] string $value): bool
    {
        $result = @preg_match($this->pattern, $value);
        if ($result !== false) {
            return $result === 1;
        }

        // Invalid UTF-8 is invalid input to a Unicode pattern. Engine failures
        // are not ordinary mismatches and must not be inverted into success.
        if (preg_last_error() === PREG_BAD_UTF8_ERROR) {
            return false;
        }

        throw new \RuntimeException('Regular expression execution failed: ' . preg_last_error_msg());
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::NO_MATCH_MESSAGE_ID => 'The value format is invalid.',
        ];
    }
}
