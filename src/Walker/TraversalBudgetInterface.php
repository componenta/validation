<?php

declare(strict_types=1);

namespace Componenta\Validation\Walker;

use Componenta\Validation\Exception\ValidationLimitExceededInterface;
use Componenta\Validation\Field\FieldPath;

/** Accounts for traversal work in one validation run, including non-yielded nodes. */
interface TraversalBudgetInterface
{
    /** @throws ValidationLimitExceededInterface Before a visit exceeding the configured limits. */
    public function visit(FieldPath $path): void;
}
