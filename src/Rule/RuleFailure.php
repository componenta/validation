<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violation;

/** A failed evaluation, including a failure that deliberately has no messages. */
final readonly class RuleFailure
{
    /** @var list<Violation> */
    public array $violations;

    public function __construct(Violation ...$violations)
    {
        $this->violations = array_values($violations);
    }
}
