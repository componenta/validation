<?php

declare(strict_types=1);

namespace Componenta\Validation\Exception;

use RuntimeException;

/** Validation could not complete within the configured resource budget. */
final class ValidationLimitExceeded extends RuntimeException implements ValidationLimitExceededInterface
{
    public function __construct(public readonly string $limit)
    {
        parent::__construct('Validation resource limit exceeded: ' . $limit . '.');
    }
}
