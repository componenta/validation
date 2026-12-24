<?php
declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\RuleAttribute;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;

/**
 * @internal Native attribute discovery and explicit resolution of delegated validator declarations.
 * @phpstan-type PropertyMetadata array{rules: list<int>, validate: list<int>, attributes: list<int>, field: list<int>}
 * @phpstan-type PrivatePropertyMetadata array{class: class-string, name: string, locations: PropertyMetadata}
 * @phpstan-type Metadata array{properties: array<string, PropertyMetadata>, inherited_private: list<PrivatePropertyMetadata>, validated_by: list<int>, complete: bool}
 */
final class AttributeMetadata
{
    /** Inspect locations without evaluating arguments or constructing rule instances.
     *  @param ReflectionClass<covariant object> $class
     *  @return Metadata
     */
    public static function inspect(ReflectionClass $class): array
    {
        $properties = [];
        $complete = true;
        foreach ($class->getProperties() as $property) {
            $locations = self::inspectProperty($property, $complete);
            if (self::hasRules($locations)) {
                $properties[$property->getName()] = $locations;
            }
        }

        // ReflectionClass::getProperties() omits private ancestor properties.
        // Each is a distinct declaration, even if a descendant reuses its name.
        // Keep the existing name-keyed metadata intact for compiled maps, and
        // signal that this class requires native resolution.
        $inheritedPrivate = [];
        for ($parent = $class->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) {
            foreach ($parent->getProperties(ReflectionProperty::IS_PRIVATE) as $property) {
                if ($property->getDeclaringClass()->getName() !== $parent->getName()) {
                    continue;
                }

                $locations = self::inspectProperty($property, $complete);
                if (self::hasRules($locations)) {
                    $inheritedPrivate[] = [
                        'class' => $parent->getName(),
                        'name' => $property->getName(),
                        'locations' => $locations,
                    ];
                    $complete = false;
                }
            }
        }

        $validatedBy = [];
        foreach ($class->getAttributes() as $position => $attribute) {
            if (is_a($attribute->getName(), ValidatedBy::class, true)) {
                $validatedBy[] = $position;
            }
            if (!self::isLoaded($attribute->getName())) {
                $complete = false;
            }
        }

        return [
            'properties' => $properties,
            'inherited_private' => $inheritedPrivate,
            'validated_by' => $validatedBy,
            'complete' => $complete,
        ];
    }

    /**
     * Resolve only an explicitly declared validator service.
     * Both native providers must enforce the same conflict policy.
     *
     * @param ReflectionClass<object> $class
     * @param Metadata $metadata
     * @return class-string<ValidatorInterface>|null
     */
    public static function delegatedService(ReflectionClass $class, array $metadata): ?string
    {
        $positions = $metadata['validated_by'];
        if ($positions === []) {
            return null;
        }
        if (count($positions) !== 1) {
            throw new InvalidArgumentException(sprintf('Class "%s" declares #[ValidatedBy] more than once.', $class->getName()));
        }
        if ($metadata['properties'] !== [] || $metadata['inherited_private'] !== []) {
            throw new InvalidArgumentException(sprintf(
                'Class "%s" cannot combine #[ValidatedBy] with property validation attributes.', $class->getName(),
            ));
        }

        /** @var ValidatedBy $attribute */
        $attribute = $class->getAttributes()[$positions[0]]->newInstance();
        $service = $attribute->validator;
        if (!is_a($service, ValidatorInterface::class, true)) {
            throw new InvalidArgumentException(sprintf(
                '#[ValidatedBy] on "%s" must reference a class or interface implementing %s; got "%s".',
                $class->getName(), ValidatorInterface::class, $service,
            ));
        }
        return $service;
    }

    /** @return PropertyMetadata */
    private static function inspectProperty(ReflectionProperty $property, bool &$complete): array
    {
        $locations = ['rules' => [], 'validate' => [], 'attributes' => [], 'field' => []];
        foreach ($property->getAttributes() as $position => $attribute) {
            $name = $attribute->getName();
            if (is_a($name, RuleInterface::class, true)) {
                $locations['rules'][] = $position;
            }
            if (is_a($name, Validate::class, true)) {
                $locations['validate'][] = $position;
            }
            if (is_a($name, RuleAttribute::class, true)) {
                $locations['attributes'][] = $position;
            }
            if (is_a($name, Field::class, true)) {
                $locations['field'][] = $position;
            }
            if (!self::isLoaded($name)) {
                $complete = false;
            }
        }

        return $locations;
    }

    /** @param PropertyMetadata $locations */
    private static function hasRules(array $locations): bool
    {
        return $locations['rules'] !== [] || $locations['validate'] !== [] || $locations['attributes'] !== [];
    }

    private static function isLoaded(string $name): bool
    {
        return class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false);
    }
}
