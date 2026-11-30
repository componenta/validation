<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Factory\ValidatorFactoryInterface;
use Componenta\Validation\Internal\AttributeMetadata;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

class InheritedGrandparentDto
{
    #[Field('grandparent')]
    #[Required]
    private string $same;
}

class InheritedParentDto extends InheritedGrandparentDto
{
    #[Field('parent')]
    #[Validate('required')]
    private string $same;

    #[Required]
    protected string $visible;
}

final class InheritedChildDto extends InheritedParentDto
{
    #[Field('child')]
    #[Required]
    private string $same;
}

class InheritedDuplicateBaseDto
{
    #[Required]
    private string $value;
}

final class InheritedDuplicateChildDto extends InheritedDuplicateBaseDto
{
    #[Required]
    private string $value;
}

#[ValidatedBy(ValidatorInterface::class)]
final class InheritedDelegatedChildDto extends InheritedDuplicateBaseDto {}

final class InheritedAttributeContractTest extends TestCase
{
    public function testPrivateAncestorsRetainTheirOwnDeclarationsAndAliases(): void
    {
        $factory = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory($this->createStub(ContainerInterface::class), $factory), $factory);
        $validator = $provider->provide(InheritedChildDto::class);
        self::assertNotNull($validator);
        $data = ['child' => 'ok', 'visible' => 'ok', 'parent' => 'ok', 'grandparent' => 'ok'];
        self::assertTrue($validator->validate($data));

        foreach (array_keys($data) as $missing) {
            $input = $data;
            unset($input[$missing]);
            $result = $validator->validate($input);
            self::assertInstanceOf(Violations::class, $result);
            self::assertCount(1, $result);
            self::assertSame($missing, $result->items[0]->path->value);
            self::assertSame('validation.required', $result->items[0]->messageId);
        }

        $result = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['child', 'visible', 'parent', 'grandparent'], array_keys($result->groupByPath()));
    }

    public function testPrivateAncestorMetadataForcesNativeFallbackWithoutChangingOrdinaryMapEntries(): void
    {
        $metadata = AttributeMetadata::inspect(new ReflectionClass(InheritedChildDto::class));
        self::assertFalse($metadata['complete']);
        self::assertSame(['same', 'visible'], array_keys($metadata['properties']));
        self::assertSame(
            [[InheritedParentDto::class, 'same'], [InheritedGrandparentDto::class, 'same']],
            array_map(static fn (array $entry): array => [$entry['class'], $entry['name']], $metadata['inherited_private']),
        );

        $ordinary = AttributeMetadata::inspect(new ReflectionClass(InheritedGrandparentDto::class));
        self::assertTrue($ordinary['complete']);
        self::assertSame([], $ordinary['inherited_private']);
        self::assertSame(['same'], array_keys($ordinary['properties']));
    }

    public function testDuplicatePrivateFieldNamesAreRejectedRatherThanOverwritingRules(): void
    {
        $validators = $this->createMock(ValidatorFactoryInterface::class);
        $validators->expects(self::never())->method('createFrom');
        $provider = new AttributeValidationProvider($validators, new RuleFactory());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is declared by more than one property');
        $provider->provide(InheritedDuplicateChildDto::class);
    }

    public function testDelegatedValidatorCannotHideInheritedPrivateRules(): void
    {
        $validators = $this->createMock(ValidatorFactoryInterface::class);
        $validators->expects(self::never())->method('create');
        $validators->expects(self::never())->method('createFrom');
        $provider = new AttributeValidationProvider($validators, new RuleFactory());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot combine #[ValidatedBy] with property validation attributes');
        $provider->provide(InheritedDelegatedChildDto::class);
    }
}
