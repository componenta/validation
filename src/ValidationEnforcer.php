<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Exception\ValidationException;
use Componenta\Validation\Exception\ValidationExceptionInterface;
use Componenta\Validation\Exception\ValidationLimitExceededInterface;

/** Turns an ordinary validation rejection into an exception. */
final readonly class ValidationEnforcer
{
    public function __construct(private ValidatorInterface $validator) {}

    /**
     * @param iterable<array-key, mixed> $data
     * @throws ValidationExceptionInterface On validation rejection.
     * @throws ValidationLimitExceededInterface If validation cannot complete.
     */
    public function enforce(#[\SensitiveParameter] iterable $data, #[\SensitiveParameter] ?ValidationOptions $options = null): void
    {
        $result = $this->validator->validate($data, $options);
        if ($result !== true) {
            throw new ValidationException($result);
        }
    }
}
