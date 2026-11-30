<?php

declare(strict_types=1);

namespace Componenta\Validation\Field;

use Componenta\Validation\Internal\PathSyntax;
use InvalidArgumentException;
use Stringable;

/** A concrete field path, not a wildcard pattern. */
final readonly class FieldPath implements Stringable
{
    /** @var non-empty-list<string> */
    public array $segments;
    public string $value;

    /** @param array<array-key, mixed> $segments */
    private function __construct(array $segments)
    {
        if ($segments === [] || !array_is_list($segments)) {
            throw new InvalidArgumentException('Field path requires a non-empty list of segments.');
        }

        $owned = [];
        foreach ($segments as $segment) {
            if (!is_string($segment) && !is_int($segment)) {
                throw new InvalidArgumentException('Field path segments must be strings or integers.');
            }
            $owned[] = (string) $segment;
        }
        $this->segments = $owned;
        $this->value = PathSyntax::encode($owned);
    }

    public static function fromString(string $path): self
    {
        return new self(PathSyntax::parse($path));
    }

    /** @param array<array-key, mixed> $segments */
    public static function fromSegments(array $segments): self
    {
        return new self($segments);
    }

    public function child(string|int $segment): self
    {
        return new self([...$this->segments, $segment]);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function __serialize(): array
    {
        return $this->segments;
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->__construct($data);
    }
}
