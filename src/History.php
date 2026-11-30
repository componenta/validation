<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\HistoryForest;
use Countable;
use InvalidArgumentException;
use LogicException;

/** Immutable snapshot of completed top-level evaluations, not a success log. */
final class History implements Countable
{
    private ?HistoryForest $tail = null;
    private int $length = 0;
    private readonly bool $initialized;

    /** @var list<string> Materialized in execution order; O(n) time and space. */
    public array $rules {
        get => array_map(static fn (HistoryEntry $entry): string => $entry->rule, $this->entries());
    }

    /** @var list<string> Materialized in execution order; O(n) time and space. */
    public array $fields {
        get => array_map(static fn (HistoryEntry $entry): string => $entry->path->value, $this->entries());
    }

    public ?HistoryEntry $last {
        get => $this->tail?->tree->value;
    }

    public ?string $lastRule {
        get => $this->last?->rule;
    }

    public ?string $lastField {
        get => $this->last?->path->value;
    }

    public function __construct()
    {
        if (isset($this->initialized)) {
            throw new LogicException('History is already initialized.');
        }
        $this->initialized = true;
    }

    /** Append a completed evaluation in O(1), retaining the previous snapshot. */
    public function withProcessed(FieldPath $path, string $rule): self
    {
        $next = clone $this;
        $next->tail = HistoryForest::append(new HistoryEntry($path, $rule), $this->tail);
        ++$next->length;
        return $next;
    }

    public function count(): int
    {
        return $this->length;
    }

    /** @return list<HistoryEntry> */
    private function entries(): array
    {
        $entries = [];
        for ($node = $this->tail; $node !== null; $node = $node->previous) {
            $node->tree->appendNewestFirst($entries);
        }
        return array_reverse($entries);
    }

    /** @return list<array{string, string}> */
    public function __serialize(): array
    {
        return array_map(
            static fn (HistoryEntry $entry): array => [$entry->path->value, $entry->rule],
            $this->entries(),
        );
    }

    public function __unserialize(array $data): void
    {
        if (isset($this->initialized)) {
            throw new LogicException('History is already initialized.');
        }
        if (!array_is_list($data)) {
            throw new InvalidArgumentException('Invalid serialized history.');
        }

        $tail = null;
        $length = 0;
        foreach ($data as $pair) {
            if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2
                || !is_string($pair[0]) || !is_string($pair[1])) {
                throw new InvalidArgumentException('Invalid serialized history entry.');
            }
            $entry = new HistoryEntry(FieldPath::fromString($pair[0]), $pair[1]);
            $tail = HistoryForest::append($entry, $tail);
            ++$length;
        }

        $this->tail = $tail;
        $this->length = $length;
        $this->initialized = true;
    }
}
