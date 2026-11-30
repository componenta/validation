<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Stdlib\IpAddress;
use Componenta\Stdlib\IpNetwork;
use Componenta\Stdlib\IpVersion;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** Strict CIDR network with explicit prefix; host bits are rejected unless enabled. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Cidr implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.cidr.invalid';
    private readonly ?IpVersion $version;

    public string $name {
        get => 'cidr';
    }

    public function __construct(?int $version = null, private readonly bool $allowHostBits = false)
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
        if (!is_string($value) || !str_contains($value, '/')) {
            return false;
        }
        $network = IpNetwork::tryFromString($value);
        if ($network === null || ($this->version !== null && $network->version !== $this->version)) {
            return false;
        }
        if ($this->allowHostBits) {
            return true;
        }
        $address = IpAddress::tryFromString(explode('/', $value, 2)[0]);
        return $address !== null && $network->networkAddress->equals($address);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must be a valid CIDR network.'];
    }
}
