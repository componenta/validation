<?php
declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\RuleAttribute;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Internal\AttributeMetadata;
use Componenta\Validation\Rule\RuleComposer;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionProperty;

/** @internal
 *  @phpstan-import-type Metadata from AttributeMetadata
 */
final readonly class AttributeValidatorFactory
{
    public function __construct(
        private ValidatorFactoryInterface $validators,
        private RuleFactoryInterface $rules,
    ) {}

    /** @param ReflectionClass<object> $class
     *  @param Metadata $metadata
     */
    public function create(ReflectionClass $class, array $metadata): ?ValidatorInterface
    {
        $validatedBy = $metadata['validated_by'];
        if (count($validatedBy) > 1) {
            throw new InvalidArgumentException(sprintf('Class "%s" declares #[ValidatedBy] more than once.', $class->getName()));
        }
        if ($validatedBy !== []) {
            if ($metadata['properties'] !== [] || $metadata['inherited_private'] !== []) {
                throw new InvalidArgumentException(sprintf(
                    'Class "%s" cannot combine #[ValidatedBy] with property validation attributes.', $class->getName(),
                ));
            }

            /** @var ValidatedBy $attribute */
            $attribute = $class->getAttributes()[$validatedBy[0]]->newInstance();
            $service = $attribute->validator;
            self::assertService($service, $class->getName());

            return $this->validators->create($service);
        }

        $fields = [];
        foreach (self::declarations($class, $metadata) as [$property, $positions]) {
            $propertyName = $property->getName();
            if (count($positions['field']) > 1) {
                throw new InvalidArgumentException(sprintf(
                    'Property "%s::$%s" declares #[Field] more than once.', $class->getName(), $propertyName,
                ));
            }
            $attributes = $property->getAttributes();
            $instances = [];
            $instance = static function (int $position) use ($attributes, &$instances): object {
                return $instances[$position] ??= $attributes[$position]->newInstance();
            };
            $fieldRules = [];
            $alias = null;
            $ordered = array_unique([...$positions['rules'], ...$positions['validate'], ...$positions['attributes']]);
            sort($ordered, SORT_NUMERIC);
            foreach ($ordered as $position) {
                $attribute = $instance($position);
                if ($attribute instanceof RuleInterface) {
                    $fieldRules[] = $attribute;
                } elseif ($attribute instanceof Validate) {
                    $fieldRules[] = $this->rules->createRule($attribute->rules);
                    $alias ??= $attribute->as;
                } elseif ($attribute instanceof RuleAttribute) {
                    $fieldRules[] = $attribute->buildRule($this->rules);
                }
            }

            $field = $alias ?? $propertyName;
            if ($positions['field'] !== []) {
                /** @var Field $attribute */
                $attribute = $instance($positions['field'][0]);
                $field = $attribute->name;
            }
            if ($field === '') {
                throw new InvalidArgumentException(sprintf(
                    'Validation field name for "%s::$%s" must not be empty.', $class->getName(), $propertyName,
                ));
            }
            if (array_key_exists($field, $fields)) {
                throw new InvalidArgumentException(sprintf(
                    'Validation field "%s" is declared by more than one property of "%s".', $field, $class->getName(),
                ));
            }
            $fields[$field] = RuleComposer::all(...$fieldRules);
        }

        return $fields === [] ? null : $this->validators->createFrom($fields);
    }

    /** @param ReflectionClass<object> $class
     *  @param Metadata $metadata
     *  @return iterable<array{ReflectionProperty, array}>
     */
    private static function declarations(ReflectionClass $class, array $metadata): iterable
    {
        foreach ($metadata['properties'] as $name => $locations) {
            yield [$class->getProperty($name), $locations];
        }
        foreach ($metadata['inherited_private'] as $entry) {
            yield [new ReflectionProperty($entry['class'], $entry['name']), $entry['locations']];
        }
    }

    private static function assertService(string $service, string $entry): void
    {
        if (!is_a($service, ValidatorInterface::class, true)) {
            throw new InvalidArgumentException(sprintf(
                '#[ValidatedBy] on "%s" must reference a class or interface implementing %s; got "%s".',
                $entry, ValidatorInterface::class, $service,
            ));
        }
    }
}
