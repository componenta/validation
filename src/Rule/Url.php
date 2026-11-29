<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Url rule: value must be a valid URL.
 *
 * Uses PHP's filter_var with FILTER_VALIDATE_URL.
 * Optionally restricts to specific protocols.
 *
 * Example:
 *   new Url() // any valid URL
 *   new Url(['https']) // only HTTPS
 *   new Url(['http', 'https']) // HTTP or HTTPS
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Url implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.url.not_string';
    public const string INVALID_URL_MESSAGE_ID = 'validation.url.invalid';
    public const string INVALID_PROTOCOL_MESSAGE_ID = 'validation.url.invalid_protocol';

    public string $name {
        get => 'url';
    }

    /**
     * @param array<int, string>|null $protocols Allowed protocols (null = any)
     */
    public function __construct(
        private readonly ?array $protocols = null,
    ) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        if ($this->protocols !== null) {
            $scheme = parse_url($value, PHP_URL_SCHEME);
            if ($scheme === null || !in_array(strtolower($scheme), array_map('strtolower', $this->protocols), true)) {
                return false;
            }
        }
        return true;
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

        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            $violations[] = new Violation($path, self::INVALID_URL_MESSAGE_ID);
            return new RuleFailure(...$violations);
        }

        if ($this->protocols !== null) {
            $scheme = parse_url($value, PHP_URL_SCHEME);
            if ($scheme === null || !in_array(strtolower($scheme), array_map('strtolower', $this->protocols), true)) {
                $violations[] = new Violation($path, self::INVALID_PROTOCOL_MESSAGE_ID, [
                    'protocols' => implode(', ', $this->protocols),
                ]);
                return new RuleFailure(...$violations);
            }
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_URL_MESSAGE_ID => 'The URL is not valid.',
            self::INVALID_PROTOCOL_MESSAGE_ID => 'The URL must use one of these protocols: :protocols.',
        ];
    }
}
