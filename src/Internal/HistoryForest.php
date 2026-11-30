<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Persistent skew-binary list of balanced trees, newest first. */
final readonly class HistoryForest
{
    private function __construct(
        public HistoryTree $tree,
        public ?self $previous,
    ) {}

    public static function append(string $field, string $rule, ?self $tail): self
    {
        // Combine two equally sized leading trees into a perfect tree.
        // Each append allocates only a root and a forest node.
        $previous = $tail?->previous;
        if ($tail !== null && $previous !== null && $tail->tree->size === $previous->tree->size) {
            return new self(new HistoryTree($field, $rule, $tail->tree, $previous->tree), $previous->previous);
        }
        return new self(new HistoryTree($field, $rule), $tail);
    }
}
