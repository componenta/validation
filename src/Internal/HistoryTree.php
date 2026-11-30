<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Immutable, balanced tree of entries in newest-first order. */
final readonly class HistoryTree
{
    public int $size;

    public function __construct(
        public string $value,
        private ?self $newer = null,
        private ?self $older = null,
    ) {
        $this->size = 1 + ($newer?->size ?? 0) + ($older?->size ?? 0);
    }

    /** @param list<string> $values */
    public function appendNewestFirst(array &$values): void
    {
        $values[] = $this->value;
        $this->newer?->appendNewestFirst($values);
        $this->older?->appendNewestFirst($values);
    }
}
