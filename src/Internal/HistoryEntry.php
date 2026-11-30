<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Persistent skew-binary list of balanced trees, newest first. */
final readonly class HistoryEntry
{
    private function __construct(
        public HistoryTree $tree,
        public ?self $previous,
    ) {}

    public static function append(string $value, ?self $tail): self
    {
        // Combining two equally sized leading trees gives a perfect tree
        // with one new root. The forest has logarithmic depth, while each
        // append allocates only a tree root and a list entry.
        $previous = $tail?->previous;
        if ($tail !== null && $previous !== null && $tail->tree->size === $previous->tree->size) {
            return new self(new HistoryTree($value, $tail->tree, $previous->tree), $previous->previous);
        }
        return new self(new HistoryTree($value), $tail);
    }
}
