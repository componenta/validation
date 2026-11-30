<?php

declare(strict_types=1);

namespace Componenta\Validation\Exception;

use Componenta\Validation\Error\Violations;

final class ValidationException extends \RuntimeException implements ValidationExceptionInterface
{
    public function __construct(
        public readonly Violations $violations,
        string $message = 'Validation failed',
    ) {
        $fields = array_keys($violations->groupByPath());
        parent::__construct($message . ': ' . implode(', ', $fields));
    }
}
