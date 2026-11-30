<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Exception\ValidationLimitExceededInterface;

/**
 * Validator contract.
 *
 * Validates data using configured validation rules.
 * Returns true on success or nonempty violations on failure.
 * Configuration and infrastructure errors propagate as exceptions.
 */
interface ValidatorInterface
{
    /**
     * Validate the given data.
     *
     * @param iterable<array-key, mixed> $data Input data to validate
     * @param ValidationOptions|null $options Optional execution settings
     * @return true|Violations True if valid, a nonempty sequence of violations otherwise
     * @throws ValidationLimitExceededInterface When the execution budget is exhausted
     */
    public function validate(#[\SensitiveParameter] iterable $data, #[\SensitiveParameter] ?ValidationOptions $options = null): true|Violations;
}
