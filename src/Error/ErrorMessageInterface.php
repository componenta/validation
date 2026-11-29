<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

/** Immutable, detached validation error metadata and formatted message. */
interface ErrorMessageInterface extends \Stringable
{
    public Violation $violation { get; }

    public function toString(): string;
}
