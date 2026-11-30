<?php

declare(strict_types=1);

namespace Componenta\Validation\Provider;

use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Internal\AttributeMetadata;
use Componenta\Validation\ValidatorInterface;
use Psr\Container\ContainerInterface;
use ReflectionAttribute;
use ReflectionClass;

/**
 * Validation provider using ValidatedBy attribute.
 *
 * Scans classes for ValidatedBy attribute and resolves validator from container.
 * Provides automatic validator discovery for classes marked with ValidatedBy.
 */
final readonly class ValidatedByProvider implements ValidationProviderInterface
{
    /**
     * @param ContainerInterface $container DI container for resolving validators
     */
    public function __construct(
        private ContainerInterface $container,
    ) {}

    public function provide(string $entryId): ?ValidatorInterface
    {
        if (!class_exists($entryId)) {
            return null;
        }

        $class = new ReflectionClass($entryId);
        if ($class->getAttributes(ValidatedBy::class, ReflectionAttribute::IS_INSTANCEOF) === []) {
            return null;
        }
        $validatorClass = AttributeMetadata::delegatedService($class, AttributeMetadata::inspect($class));

        if ($validatorClass === null) {
            return null;
        }

        $validator = $this->container->get($validatorClass);
        if (!$validator instanceof ValidatorInterface) {
            throw new \InvalidArgumentException(sprintf('Validator service "%s" must implement %s.', $validatorClass, ValidatorInterface::class));
        }
        return $validator;
    }
}
