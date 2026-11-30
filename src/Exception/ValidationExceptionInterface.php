<?php

declare(strict_types=1);

namespace Componenta\Validation\Exception;

use Componenta\Validation\Error\Violations;

/** Ordinary validation rejection, distinct from an aborted or failed execution. */
interface ValidationExceptionInterface extends \Throwable
{
    public Violations $violations { get; }
}
