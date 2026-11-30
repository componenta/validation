<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Shared diagnostic label for a snapshotted membership list. */
final class MembershipLabel
{
    /** @var list<resource> */
    private readonly array $resources;
    private readonly bool $usesPrecision;
    private string|false|null $lastPrecision = null;
    /** @var list<string> */
    private array $lastResourceTypes = [];
    private ?string $label = null;

    /** @param array<array-key, mixed> $values */
    public function __construct(#[\SensitiveParameter] private readonly array $values)
    {
        $resources = [];
        $usesPrecision = false;
        foreach ($values as $value) {
            if (is_resource($value)) {
                $resources[] = $value;
            } elseif (is_float($value) && is_finite($value)) {
                $usesPrecision = true;
            }
        }
        $this->resources = $resources;
        $this->usesPrecision = $usesPrecision;
    }

    public function value(): string
    {
        // Finite float rendering depends on the current precision, not on
        // each individual float's identity. Borrowed resources can close.
        $precision = $this->usesPrecision ? ini_get('precision') : null;
        $resourceTypes = array_map(gettype(...), $this->resources);
        if ($this->label === null || $precision === false || $precision !== $this->lastPrecision
            || $resourceTypes !== $this->lastResourceTypes) {
            $this->label = implode(', ', array_map(self::stringify(...), $this->values));
            $this->lastPrecision = $precision;
            $this->lastResourceTypes = $resourceTypes;
        }
        return $this->label;
    }

    private static function stringify(#[\SensitiveParameter] mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        return is_scalar($value) ? ScalarLabel::stringify($value) : gettype($value);
    }
}
