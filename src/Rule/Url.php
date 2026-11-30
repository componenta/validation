<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use InvalidArgumentException;

/** URL syntax check, not an SSRF or URL ownership check. HTTP(S) by default. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Url implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.url.not_string';
    public const string INVALID_URL_MESSAGE_ID = 'validation.url.invalid';
    public const string INVALID_PROTOCOL_MESSAGE_ID = 'validation.url.invalid_protocol';

    /** @var non-empty-list<string>|null */
    private readonly ?array $protocols;
    public string $name { get => 'url'; }

    /** @param non-empty-list<string>|null $protocols null explicitly permits any syntactically valid scheme. */
    public function __construct(?array $protocols = ['http', 'https'])
    {
        if ($protocols === null) {
            $this->protocols = null;
            return;
        }
        if ($protocols === [] || !array_is_list($protocols)) {
            throw new InvalidArgumentException('Expected a non-empty list of allowed schemes.');
        }
        $normalized = [];
        foreach ($protocols as $scheme) {
            if (!is_string($scheme) || preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*\z/', $scheme) !== 1) {
                throw new InvalidArgumentException('Invalid URL scheme.');
            }
            $normalized[] = strtolower($scheme);
        }
        $this->protocols = array_values(array_unique($normalized));
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->failure($value) === null;
    }

    private function failure(#[\SensitiveParameter] mixed $value): ?string
    {
        if (!is_string($value)) {
            return self::NOT_STRING_MESSAGE_ID;
        }
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return self::INVALID_URL_MESSAGE_ID;
        }
        if ($this->protocols !== null) {
            $scheme = parse_url($value, PHP_URL_SCHEME);
            if (!is_string($scheme) || !in_array(strtolower($scheme), $this->protocols, true)) {
                return self::INVALID_PROTOCOL_MESSAGE_ID;
            }
        }
        return null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $failure = $this->failure($field->value);
        if ($failure === null) {
            return true;
        }
        $parameters = match ($failure) {
            self::NOT_STRING_MESSAGE_ID => ['type' => get_debug_type($field->value)],
            self::INVALID_PROTOCOL_MESSAGE_ID => ['protocols' => implode(', ', $this->protocols ?? [])],
            default => [],
        };
        return new Violations(new Violation($field->path, $failure, $parameters));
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
