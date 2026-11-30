<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Internal\HistoryEntry;
use InvalidArgumentException;
use LogicException;

/**
 * Immutable snapshot of completed top-level field and rule names.
 * The two sequences may be seeded independently; order and duplicates are retained.
 */
final class History
{
    private ?HistoryEntry $ruleTail;
    private ?HistoryEntry $fieldTail;
    private readonly bool $initialized;

    /** @var list<string> */
    public array $rules {
        get => self::values($this->ruleTail);
    }

    /** @var list<string> */
    public array $fields {
        get => self::values($this->fieldTail);
    }

    public ?string $lastRule {
        get => $this->ruleTail?->tree->value;
    }

    public ?string $lastField {
        get => $this->fieldTail?->tree->value;
    }

    /** @param list<string> $rules
     * @param list<string> $fields
     */
    public function __construct(array $rules = [], array $fields = [])
    {
        if (isset($this->initialized)) {
            throw new LogicException('History is already initialized.');
        }
        $ruleTail = self::tail($rules);
        $fieldTail = self::tail($fields);
        $this->ruleTail = $ruleTail;
        $this->fieldTail = $fieldTail;
        $this->initialized = true;
    }

    /** @param list<string> $rules */
    public function withRules(array $rules): self
    {
        $tail = self::tail($rules);
        $next = clone $this;
        $next->ruleTail = $tail;
        return $next;
    }

    /** @param list<string> $fields */
    public function withFields(array $fields): self
    {
        $tail = self::tail($fields);
        $next = clone $this;
        $next->fieldTail = $tail;
        return $next;
    }

    /** Append a completed top-level field and rule without altering this snapshot. */
    public function withProcessed(string $field, string $rule): self
    {
        $next = clone $this;
        $next->ruleTail = HistoryEntry::append($rule, $this->ruleTail);
        $next->fieldTail = HistoryEntry::append($field, $this->fieldTail);
        return $next;
    }

    /** @param list<string> $values */
    private static function tail(array $values): ?HistoryEntry
    {
        if (!array_is_list($values)) {
            throw new InvalidArgumentException('History requires a list of strings.');
        }
        $tail = null;
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException('History requires a list of strings.');
            }
            $tail = HistoryEntry::append($value, $tail);
        }
        return $tail;
    }

    /** @return list<string> */
    private static function values(?HistoryEntry $tail): array
    {
        $values = [];
        for ($entry = $tail; $entry !== null; $entry = $entry->previous) {
            $entry->tree->appendNewestFirst($values);
        }
        return array_reverse($values);
    }

    public function __serialize(): array
    {
        return [$this->rules, $this->fields];
    }

    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 2 || !is_array($data[0]) || !is_array($data[1])) {
            throw new InvalidArgumentException('Invalid serialized history.');
        }
        $this->__construct($data[0], $data[1]);
    }
}
