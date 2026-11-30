<?php

declare(strict_types=1);

namespace Componenta\Validation\Exception;

/** A validation was aborted without determining its final result. */
interface ValidationLimitExceededInterface extends \Throwable
{
    public string $limit { get; }
}
