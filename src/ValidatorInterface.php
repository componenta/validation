<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Exception\ValidationLimitExceededInterface;

/**
 * Validator contract.
 *
 * Validates data using configured validation rules.
 * Returns true on success or error collector on failure.
 * Configuration and infrastructure errors propagate as exceptions.
 */
interface ValidatorInterface
{
    /**
     * Validate the given data.
     *
     * @param iterable<array-key, mixed> $data Input data to validate
     * @param ValidationOptions|null $options Optional execution settings
     * @return true|ErrorMessageCollectorInterface True if valid, error collector otherwise
     * @throws ValidationLimitExceededInterface When the execution budget is exhausted
     */
    public function validate(#[\SensitiveParameter] iterable $data, ?ValidationOptions $options = null): true|ErrorMessageCollectorInterface;
}
