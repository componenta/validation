<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal One parsed rule call; nested arguments are nonempty sequences of calls. */
final readonly class RuleCall
{
    /** @param list<scalar|null|non-empty-list<self>> $arguments */
    public function __construct(public string $name, public array $arguments) {}
}
