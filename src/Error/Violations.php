<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use Countable;
use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

/**
 * An immutable, nonempty sequence of validation violations in evaluation order.
 * @implements IteratorAggregate<int, Violation>
 */
final readonly class Violations implements Countable, IteratorAggregate
{
    /** @var non-empty-list<Violation> */
    public array $items;

    public function __construct(Violation $first, Violation ...$rest)
    {
        $this->items = [$first, ...array_values($rest)];
    }

    public function count(): int
    {
        return count($this->items);
    }

    public function getIterator(): Traversable
    {
        yield from $this->items;
    }

    /** @return array<array-key, non-empty-list<Violation>> */
    public function groupByPath(): array
    {
        $groups = [];
        foreach ($this->items as $violation) {
            $groups[$violation->path->value][] = $violation;
        }
        return $groups;
    }

    /** @return non-empty-list<Violation> */
    public function __serialize(): array
    {
        return $this->items;
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        if ($data === [] || !array_is_list($data)) {
            throw new InvalidArgumentException('Serialized violations must be a nonempty list.');
        }
        foreach ($data as $violation) {
            if (!$violation instanceof Violation) {
                throw new InvalidArgumentException('Invalid serialized violation.');
            }
        }
        $this->__construct(...$data);
    }
}
