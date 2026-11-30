<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Identity\Uuid as IdentityUuid;
use Componenta\Identity\UuidVariant;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** RFC 9562 canonical textual UUID. Nil and Max require explicit permission. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Uuid implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.uuid.not_string';
    public const string INVALID_UUID_MESSAGE_ID = 'validation.uuid.invalid';
    public const string INVALID_VERSION_MESSAGE_ID = 'validation.uuid.invalid_version';

    public string $name {
        get => 'uuid';
    }

    public function __construct(
        private readonly ?int $version = null,
        private readonly bool $allowNil = false,
        private readonly bool $allowMax = false,
    ) {
        if ($version !== null && ($version < 1 || $version > 8)) {
            throw new InvalidArgumentException('UUID version must be between 1 and 8.');
        }
        if ($version !== null && ($allowNil || $allowMax)) {
            throw new InvalidArgumentException('Nil/Max UUID cannot be combined with a required version.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $uuid = $this->parse($value);
        return $uuid !== null && ($this->version === null || $uuid->version === $this->version);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        if (!is_string($field->value)) {
            return new Violations(new Violation($field->path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($field->value),
            ]));
        }
        $uuid = $this->parse($field->value);
        if ($uuid === null) {
            return new Violations(new Violation($field->path, self::INVALID_UUID_MESSAGE_ID));
        }
        if ($this->version !== null && $uuid->version !== $this->version) {
            return new Violations(new Violation($field->path, self::INVALID_VERSION_MESSAGE_ID, [
                'expected' => $this->version,
                'actual' => $uuid->version,
            ]));
        }
        return true;
    }

    private function parse(#[\SensitiveParameter] mixed $value): ?IdentityUuid
    {
        // Identity's parser accepts surrounding whitespace for value-object
        // construction. Validation checks the original canonical text.
        if (!is_string($value) || strlen($value) !== 36) {
            return null;
        }
        try {
            $uuid = IdentityUuid::fromString($value);
        } catch (InvalidArgumentException) {
            return null;
        }
        if ($uuid->bytes === str_repeat("\0", 16)) {
            return $this->allowNil ? $uuid : null;
        }
        if ($uuid->bytes === str_repeat("\xff", 16)) {
            return $this->allowMax ? $uuid : null;
        }
        return $uuid->variant === UuidVariant::Rfc && $uuid->version >= 1 && $uuid->version <= 8
            ? $uuid
            : null;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_UUID_MESSAGE_ID => 'The value is not a valid UUID.',
            self::INVALID_VERSION_MESSAGE_ID => 'Expected UUID version :expected, got version :actual.',
        ];
    }
}
