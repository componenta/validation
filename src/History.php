<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\HistoryForest;
use Componenta\Validation\Internal\HistoryTree;
use Closure;
use Countable;
use InvalidArgumentException;
use LogicException;

/** Immutable snapshot of completed top-level evaluations, not a success log. */
final class History implements Countable
{
    private ?HistoryForest $tail = null;
    /** @var int<0, max> */
    private int $length = 0;
    private bool $initialized = false;

    /** @var list<string> Materialized in execution order; O(n) time and space. */
    public array $rules {
        get => $this->values(static fn (HistoryTree $entry): string => $entry->rule);
    }

    /** @var list<string> Materialized in execution order; O(n) time and space. */
    public array $fields {
        get => $this->values(static fn (HistoryTree $entry): string => $entry->field);
    }

    /** Materializes the typed path on demand; compare entry values, not identity. */
    public ?HistoryEntry $last {
        get => $this->tail === null ? null : new HistoryEntry(
            FieldPath::fromString($this->tail->tree->field),
            $this->tail->tree->rule,
        );
    }

    public ?string $lastRule {
        get => $this->tail?->tree->rule;
    }

    public ?string $lastField {
        get => $this->tail?->tree->field;
    }

    public function __construct()
    {
        if ($this->initialized) {
            throw new LogicException('History is already initialized.');
        }
        $this->initialized = true;
    }

    /** Append a completed evaluation in O(1), retaining the previous snapshot. */
    public function withProcessed(FieldPath $path, string $rule): self
    {
        $next = clone $this;
        $next->tail = HistoryForest::append($path->value, $rule, $this->tail);
        ++$next->length;
        return $next;
    }

    public function count(): int
    {
        return $this->length;
    }

    /**
     * @template T
     * @param Closure(HistoryTree): T $project
     * @return list<T>
     */
    private function values(Closure $project): array
    {
        $values = [];
        for ($node = $this->tail; $node !== null; $node = $node->previous) {
            $node->tree->appendNewestFirst($values, $project);
        }
        return array_reverse($values);
    }

    /** @return list<array{string, string}> */
    public function __serialize(): array
    {
        return $this->values(static fn (HistoryTree $entry): array => [$entry->field, $entry->rule]);
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        if ($this->initialized) {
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
            $field = FieldPath::fromString($pair[0])->value;
            $tail = HistoryForest::append($field, $pair[1], $tail);
            ++$length;
        }

        $this->tail = $tail;
        $this->length = $length;
        $this->initialized = true;
    }
}
