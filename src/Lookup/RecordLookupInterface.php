<?php

declare(strict_types=1);

namespace Componenta\Validation\Lookup;

/** A configured existence check. False means no record, never a provider failure. */
interface RecordLookupInterface
{
    public function exists(#[\SensitiveParameter] int|string $value): bool;
}
