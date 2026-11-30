<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Closure;

/** @internal Immutable, balanced tree of paired evaluations in newest-first order. */
final readonly class HistoryTree
{
    public int $size;

    public function __construct(
        public string $field,
        public string $rule,
        private ?self $newer = null,
        private ?self $older = null,
    ) {
        $this->size = 1 + ($newer?->size ?? 0) + ($older?->size ?? 0);
    }

    /**
     * @template T
     * @param list<T> $values
     * @param Closure(self): T $project
     */
    public function appendNewestFirst(array &$values, Closure $project): void
    {
        $values[] = $project($this);
        $this->newer?->appendNewestFirst($values, $project);
        $this->older?->appendNewestFirst($values, $project);
    }
}
