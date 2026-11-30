<?php

declare(strict_types=1);

namespace Componenta\Validation\Field;

use Componenta\Validation\Internal\ValidationData;

/** A field observation; objects and resources in the value remain borrowed. */
final readonly class FieldValue
{
    private function __construct(
        public FieldPath $path,
        public bool $present,
        #[\SensitiveParameter] public mixed $value,
    ) {}

    public static function present(FieldPath $path, #[\SensitiveParameter] mixed $value): self
    {
        return new self($path, true, ValidationData::snapshotValue($value));
    }

    /** @internal Only for values taken from a reference-free validation snapshot. */
    public static function fromSnapshot(FieldPath $path, #[\SensitiveParameter] mixed $value): self
    {
        return new self($path, true, $value);
    }

    public static function missing(FieldPath $path): self
    {
        return new self($path, false, null);
    }

    public function __serialize(): array
    {
        throw new \LogicException('Field observations cannot be serialized.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Field observations cannot be unserialized.');
    }

    public function __debugInfo(): array
    {
        return ['path' => $this->path, 'present' => $this->present, 'type' => get_debug_type($this->value)];
    }
}
