<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Entries already charged during preflight of one yielded array. */
final class BufferedInputCredit
{
    private int $nodes = 0;
    private int $bytes = 0;

    public function record(int $bytes): void
    {
        ++$this->nodes;
        $this->bytes += $bytes;
    }

    /** Charge only the excess when revisiting a retained array. */
    public function chargeNode(): int
    {
        if ($this->nodes === 0) {
            return 1;
        }
        --$this->nodes;
        return 0;
    }

    public function chargeBytes(int $bytes): int
    {
        $covered = min($this->bytes, $bytes);
        $this->bytes -= $covered;
        return $bytes - $covered;
    }
}
