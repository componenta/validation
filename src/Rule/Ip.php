<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Stdlib\IpAddress;
use Componenta\Stdlib\IpVersion;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** Strict IPv4/IPv6 address syntax, without surrounding whitespace. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Ip implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.ip.invalid';
    private readonly ?IpVersion $version;

    public string $name {
        get => 'ip';
    }

    public function __construct(?int $version = null)
    {
        $this->version = match ($version) {
            null => null,
            4 => IpVersion::V4,
            6 => IpVersion::V6,
            default => throw new InvalidArgumentException('IP version must be 4 or 6.'),
        };
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value) || trim($value, ' ') !== $value) {
            return false;
        }
        $address = IpAddress::tryFromString($value);
        return $address !== null && ($this->version === null || $address->version === $this->version);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must be a valid IP address.'];
    }
}
