<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;

/** One completed top-level rule evaluation, whether successful or rejected. */
final readonly class HistoryEntry
{
    public function __construct(
        public FieldPath $path,
        public string $rule,
    ) {}
}
