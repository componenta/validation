<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Attribute;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Provider\CompositeValidationProvider;
use Componenta\Validation\Provider\MappedValidationProvider;
use Componenta\Validation\Provider\ValidatedByProvider;
use Componenta\Validation\Provider\ValidationProviderInterface;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

interface ResolutionValidatorContract extends ValidatorInterface {}

#[ValidatedBy(ResolutionValidatorContract::class)]
final class ResolutionDto {}

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class ResolutionAttribute extends ValidatedBy {}

#[ResolutionAttribute(ResolutionValidatorContract::class)]
final class ResolutionDerivedDto {}

#[ValidatedBy(\stdClass::class)]
final class ResolutionInvalidDto {}

#[ValidatedBy(ResolutionValidatorContract::class)]
#[ResolutionAttribute(ResolutionValidatorContract::class)]
final class ResolutionDuplicateDto {}

#[ValidatedBy(ResolutionValidatorContract::class)]
final class ResolutionConflictingDto
{
    #[Required]
    public string $value;
}

class ResolutionPrivateParentDto
{
    #[Required]
    private string $value;
}

#[ResolutionAttribute(ResolutionValidatorContract::class)]
final class ResolutionConflictingInheritedDto extends ResolutionPrivateParentDto {}

final class ResolutionUnrelatedPropertyDto
{
    #[ResolutionNeverLoadPropertyAttribute]
    public string $value;
}

final class ProviderServiceResolutionContractTest extends TestCase
{
    #[DataProvider('invalidServices')]
    public function testConfiguredServicesCannotSilentlyFallBack(string $providerType, mixed $service): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with(ResolutionValidatorContract::class)->willReturn($service);
        $fallback = $this->createMock(ValidationProviderInterface::class);
        $fallback->expects(self::never())->method('provide');

        $provider = match ($providerType) {
            'mapped' => $this->mapped($container),
            'attribute' => new ValidatedByProvider($container),
        };
        $chain = new CompositeValidationProvider($provider, $fallback);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validator service "' . ResolutionValidatorContract::class . '" must implement ' . ValidatorInterface::class);
        $chain->provide(ResolutionDto::class);
    }

    public static function invalidServices(): iterable
    {
        foreach (['mapped', 'attribute'] as $providerType) {
            yield $providerType . ' null' => [$providerType, null];
            yield $providerType . ' wrong type' => [$providerType, new \stdClass()];
        }
    }

    public function testAbsentMappingsAndAttributesDoNotRequestServices(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $mapped = $this->mapped($container);
        self::assertNull($mapped->provide('unknown'));
        $delegated = new ValidatedByProvider($container);
        self::assertNull($delegated->provide(\stdClass::class));
        self::assertNull($delegated->provide('missing-service'));
    }

    public function testDelegationOnlyProviderDoesNotInspectPropertiesWithoutDelegation(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $attempts = [];
        $loader = static function (string $class) use (&$attempts): void {
            if ($class === __NAMESPACE__ . '\ResolutionNeverLoadPropertyAttribute') {
                $attempts[] = $class;
                throw new \LogicException('Unrelated property metadata must not be loaded.');
            }
        };
        spl_autoload_register($loader, prepend: true);
        try {
            self::assertNull((new ValidatedByProvider($container))->provide(ResolutionUnrelatedPropertyDto::class));
            self::assertSame([], $attempts);
        } finally {
            spl_autoload_unregister($loader);
        }
    }

    public function testAddingAndPrependingProvidersPreservesPriorityAndStopsAtTheFirstMatch(): void
    {
        $entry = 'configured-entry';
        $firstValidator = $this->createStub(ValidatorInterface::class);
        $secondValidator = $this->createStub(ValidatorInterface::class);
        $calls = [];
        $provider = static function (string $name, ?ValidatorInterface $validator) use (&$calls, $entry): ValidationProviderInterface {
            return new class($name, $validator, $calls, $entry) implements ValidationProviderInterface {
                public function __construct(
                    private readonly string $name,
                    private readonly ?ValidatorInterface $validator,
                    private array &$calls,
                    private readonly string $entry,
                ) {}

                public function provide(string $entryId): ?ValidatorInterface
                {
                    if ($entryId !== $this->entry) {
                        throw new \LogicException('The provider received the wrong entry.');
                    }
                    $this->calls[] = $this->name;
                    return $this->validator;
                }
            };
        };

        $chain = new CompositeValidationProvider(initial: $provider('initial', null));
        self::assertNull($chain->provide($entry));
        self::assertSame(['initial'], $calls);

        $chain->add($provider('first', $firstValidator));
        $chain->add($provider('second', $secondValidator));
        $calls = [];
        self::assertSame($firstValidator, $chain->provide($entry));
        self::assertSame(['initial', 'first'], $calls);

        $chain->prepend($provider('priority', $secondValidator));
        $calls = [];
        self::assertSame($secondValidator, $chain->provide($entry));
        self::assertSame(['priority'], $calls);
    }

    public function testMappingPresenceAndReplacementDoNotResolveServicesEagerly(): void
    {
        $first = $this->createStub(ValidatorInterface::class);
        $second = $this->createStub(ValidatorInterface::class);
        $resolved = [];
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(2))->method('get')->willReturnCallback(
            static function (string $id) use (&$resolved, $first, $second): ValidatorInterface {
                $resolved[] = $id;
                return match ($id) {
                    'first-service' => $first,
                    'second-service' => $second,
                    default => throw new \LogicException('Unexpected validator resolution.'),
                };
            },
        );
        $provider = new MappedValidationProvider($container);
        self::assertFalse($provider->has('entry'));
        $provider->register('entry', 'first-service');
        self::assertTrue($provider->has('entry'));
        self::assertFalse($provider->has('ENTRY'));
        self::assertSame([], $resolved);
        self::assertSame($first, $provider->provide('entry'));

        $provider->register('entry', 'second-service');
        self::assertTrue($provider->has('entry'));
        self::assertSame(['first-service'], $resolved);
        self::assertSame($second, $provider->provide('entry'));
        self::assertSame(['first-service', 'second-service'], $resolved);
    }

    public function testValidServicesRetainIdentityIncludingDerivedAttributes(): void
    {
        $validator = $this->createStub(ResolutionValidatorContract::class);
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::exactly(3))->method('get')->with(ResolutionValidatorContract::class)->willReturn($validator);

        self::assertSame($validator, $this->mapped($container)->provide(ResolutionDto::class));
        $provider = new ValidatedByProvider($container);
        self::assertSame($validator, $provider->provide(ResolutionDto::class));
        self::assertSame($validator, $provider->provide(ResolutionDerivedDto::class));
    }

    #[DataProvider('invalidAttributes')]
    public function testInvalidAttributeConfigurationsFailBeforeContainerAccess(string $entry, string $message): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::never())->method('get');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        (new ValidatedByProvider($container))->provide($entry);
    }

    public static function invalidAttributes(): iterable
    {
        yield [ResolutionInvalidDto::class, 'must reference a class or interface implementing'];
        yield [ResolutionDuplicateDto::class, 'declares #[ValidatedBy] more than once'];
        yield [ResolutionConflictingDto::class, 'cannot combine #[ValidatedBy] with property validation attributes'];
        yield [ResolutionConflictingInheritedDto::class, 'cannot combine #[ValidatedBy] with property validation attributes'];
    }

    #[DataProvider('invalidMappings')]
    public function testInvalidMappingsAreRejected(string $entry, string $service): void
    {
        $provider = $this->mapped($this->createStub(ContainerInterface::class));
        $this->expectException(InvalidArgumentException::class);
        $provider->register($entry, $service);
    }

    public static function invalidMappings(): iterable
    {
        yield ['', 'service'];
        yield ['entry', ''];
        yield [' ', 'service'];
        yield ['entry', "\t"];
    }

    private function mapped(ContainerInterface $container): MappedValidationProvider
    {
        $provider = new MappedValidationProvider($container);
        $provider->register(ResolutionDto::class, ResolutionValidatorContract::class);
        return $provider;
    }

    public function testCompositeProviderRejectsDirectAndIndirectCyclesAtomically(): void
    {
        $first = new CompositeValidationProvider();
        $second = new CompositeValidationProvider($first);
        $third = new CompositeValidationProvider($second);

        foreach ([
            static fn () => $first->add($first),
            static fn () => $first->prepend($first),
            static fn () => $first->add($third),
            static fn () => $first->prepend($third),
            static fn () => $first->__construct($third),
        ] as $mutation) {
            try {
                $mutation();
                self::fail('A recursive provider chain was accepted.');
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Composite validation providers cannot contain cycles.', $exception->getMessage());
            }
            self::assertNull($third->provide('unknown'));
        }

        $shared = new CompositeValidationProvider();
        $left = new CompositeValidationProvider($shared);
        $right = new CompositeValidationProvider($shared);
        $root = new CompositeValidationProvider($left);
        $root->prepend($right);
        self::assertNull($root->provide('unknown'));
        try {
            $shared->add($root);
            self::fail('A cycle through a shared subchain was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertNull($root->provide('unknown'));
        }
    }
}
