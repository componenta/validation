<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\HistoryEntry;

/** @internal Immutable, balanced tree of paired evaluations in newest-first order. */
final readonly class HistoryTree
{
    public int $size;

    public function __construct(
        public HistoryEntry $value,
        private ?self $newer = null,
        private ?self $older = null,
    ) {
        $this->size = 1 + ($newer?->size ?? 0) + ($older?->size ?? 0);
    }

    /** @param list<HistoryEntry> $values */
    public function appendNewestFirst(array &$values): void
    {
        $values[] = $this->value;
        $this->newer?->appendNewestFirst($values);
        $this->older?->appendNewestFirst($values);
    }
}
