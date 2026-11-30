<?php

declare(strict_types=1);

namespace Componenta\Validation\Provider;

use Componenta\Validation\ValidatorInterface;
use Psr\Container\ContainerInterface;

/**
 * Validation provider using static mapping.
 *
 * Resolves validators from container based on explicitly registered mappings.
 * Requires manual registration of entity-to-validator mappings.
 */
final class MappedValidationProvider implements ValidationProviderInterface
{
    /** @var array<string, non-empty-string> */
    private array $validators = [];

    /**
     * @param ContainerInterface $container DI container for resolving validators
     */
    public function __construct(
        private readonly ContainerInterface $container,
    ) {}

    public function provide(string $entryId): ?ValidatorInterface
    {
        if (!isset($this->validators[$entryId])) {
            return null;
        }

        $service = $this->validators[$entryId];
        $validator = $this->container->get($service);
        if (!$validator instanceof ValidatorInterface) {
            throw new \InvalidArgumentException(sprintf('Validator service "%s" must implement %s.', $service, ValidatorInterface::class));
        }
        return $validator;
    }

    /**
     * Register mapping between entity and validator.
     *
     * @param string $id Entity identifier (typically class name)
     * @param non-empty-string $validatorClass Validator class name
     */
    public function register(string $id, string $validatorClass): void
    {
        if (trim($id) === '' || trim($validatorClass) === '') {
            throw new \InvalidArgumentException('Validation mappings require non-empty entry and service IDs.');
        }
        $this->validators[$id] = $validatorClass;
    }

    /**
     * Check if validator registered for given identifier.
     *
     * @param string $id Entity identifier
     * @return bool True if validator registered
     */
    public function has(string $id): bool
    {
        return isset($this->validators[$id]);
    }
}

