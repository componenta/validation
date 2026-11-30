<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Exception\ValidationExceptionInterface;
use Componenta\Validation\Exception\ValidationLimitExceededInterface;

/**
 * Validator contract.
 *
 * Validates data using configured validation rules.
 * Returns true on success or error collector on failure.
 * Can throw exception on failure if configured via context.
 */
interface ValidatorInterface
{
    /**
     * Validate the given data.
     *
     * @param iterable<array-key, mixed> $data Input data to validate
     * @param ContextInterface|null $context Optional validation context
     * @return true|ErrorMessageCollectorInterface True if valid, error collector otherwise
     * @throws ValidationExceptionInterface When validation fails and THROW_ON_FAILURE_ATTRIBUTE is true
     * @throws ValidationLimitExceededInterface When the execution budget is exhausted
     */
    public function validate(#[\SensitiveParameter] iterable $data, ?ContextInterface $context = null): true|ErrorMessageCollectorInterface;
}
