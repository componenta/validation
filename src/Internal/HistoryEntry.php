<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Persistent list node. */
final readonly class HistoryEntry
{
    public function __construct(
        public string $value,
        public ?self $previous,
    ) {}
}
