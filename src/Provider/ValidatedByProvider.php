<?php

declare(strict_types=1);

namespace Componenta\Validation\Provider;

use Componenta\Validation\Attribute\ValidatedBy;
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

        $validatorClass = $this->scanValidatedByAttribute($entryId);

        if ($validatorClass === null) {
            return null;
        }

        $validator = $this->container->get($validatorClass);
        if (!$validator instanceof ValidatorInterface) {
            throw new \InvalidArgumentException(sprintf('Validator service "%s" must implement %s.', $validatorClass, ValidatorInterface::class));
        }
        return $validator;
    }

    /**
     * Scan class for ValidatedBy attribute and extract validator class.
     *
     * @param class-string $className Class name to scan
     * @return class-string<ValidatorInterface>|null Validator class or null
     */
    private function scanValidatedByAttribute(string $className): ?string
    {
        $reflection = new ReflectionClass($className);
        $attributes = $reflection->getAttributes(ValidatedBy::class, ReflectionAttribute::IS_INSTANCEOF);

        if ($attributes === []) {
            return null;
        }

        if (count($attributes) !== 1) {
            throw new \InvalidArgumentException(sprintf('Class "%s" declares #[ValidatedBy] more than once.', $className));
        }

        /** @var ValidatedBy $validatedBy */
        $validatedBy = $attributes[0]->newInstance();
        if (!is_a($validatedBy->validator, ValidatorInterface::class, true)) {
            throw new \InvalidArgumentException(sprintf(
                '#[ValidatedBy] on "%s" must reference a class or interface implementing %s; got "%s".',
                $className, ValidatorInterface::class, $validatedBy->validator,
            ));
        }

        return $validatedBy->validator;
    }
}
