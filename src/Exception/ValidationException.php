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
        // Paths may originate from input keys, including control characters.
        // Keep them in structured violations, never in the default message.
        parent::__construct($message);
    }
}
