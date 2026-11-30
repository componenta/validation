<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\RegexPattern;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use InvalidArgumentException;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NotRegex implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.regex.not_string';
    public const string MATCH_MESSAGE_ID = 'validation.not_regex.match';
    public const string INVALID_ENCODING_MESSAGE_ID = 'validation.regex.invalid_encoding';

    private readonly RegexPattern $pattern;
    public string $name { get => 'not_regex'; }

    /** The optional message ID must be configured in the application's dictionary. */
    public function __construct(#[\SensitiveParameter] string $pattern, private readonly ?string $messageId = null)
    {
        if ($messageId !== null && $messageId === '') {
            throw new InvalidArgumentException('Message ID must not be empty.');
        }
        $this->pattern = new RegexPattern($pattern);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && $this->pattern->match($value) === false;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        if (!is_string($field->value)) {
            return new Violations(new Violation($field->path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($field->value),
            ]));
        }
        $matched = $this->pattern->match($field->value);
        if ($matched === null) {
            return new Violations(new Violation($field->path, self::INVALID_ENCODING_MESSAGE_ID));
        }
        return $matched === false
            ? true
            : new Violations(new Violation($field->path, $this->messageId ?? self::MATCH_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_ENCODING_MESSAGE_ID => 'The value must be valid UTF-8.',
            self::MATCH_MESSAGE_ID => 'The value matches a forbidden format.',
        ];
    }
}
