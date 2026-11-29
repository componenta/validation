<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Persistent list node. */
final readonly class HistoryEntry
{
    public int $length;

    public function __construct(
        public string $value,
        public ?self $previous,
    ) {
        $this->length = ($previous?->length ?? 0) + 1;
    }
}
