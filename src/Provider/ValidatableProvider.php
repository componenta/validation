<?php

declare(strict_types=1);

namespace Componenta\Validation\Provider;

use Componenta\Validation\ValidatorInterface;
use Componenta\Validation\ValidatableInterface;
use Componenta\Validation\Factory\ValidatorFactoryInterface;

/**
 * Validation provider for self-validating objects.
 *
 * Resolves validators from classes implementing ValidatableInterface.
 * Calls static createValidator method on the class to get validator instance.
 */
final readonly class ValidatableProvider implements ValidationProviderInterface
{
    public function __construct(
        private ValidatorFactoryInterface $factory,
    ) {}

    public function provide(string $entryId): ?ValidatorInterface
    {
        // Interfaces and abstract factory methods are not executable entry
        // points. Leave them to another provider (for example a service map).
        if (!is_subclass_of($entryId, ValidatableInterface::class)
            || (new \ReflectionMethod($entryId, 'createValidator'))->isAbstract()
        ) {
            return null;
        }

        return $entryId::createValidator($this->factory);
    }
}
