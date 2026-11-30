<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Shared diagnostic label for a snapshotted membership list. */
final class MembershipLabel
{
    /** @var list<float|resource> */
    private readonly array $dynamic;
    /** @var list<string> */
    private array $lastDynamic = [];
    private ?string $label = null;

    /** @param array<array-key, mixed> $values */
    public function __construct(#[\SensitiveParameter] private readonly array $values)
    {
        // Float rendering depends on PHP precision; borrowed resources can
        // close between evaluations. Other top-level type labels are stable.
        $this->dynamic = array_values(array_filter(
            $values,
            static fn (mixed $value): bool => is_float($value) || is_resource($value),
        ));
    }

    public function value(): string
    {
        $dynamic = array_map(self::stringify(...), $this->dynamic);
        if ($this->label === null || $dynamic !== $this->lastDynamic) {
            $this->label = implode(', ', array_map(self::stringify(...), $this->values));
            $this->lastDynamic = $dynamic;
        }
        return $this->label;
    }

    private static function stringify(#[\SensitiveParameter] mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_null($value)) {
            return 'null';
        }
        return is_scalar($value) ? (string) $value : gettype($value);
    }
}
