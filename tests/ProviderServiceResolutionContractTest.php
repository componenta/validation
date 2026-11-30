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
        self::assertNull((new ValidatedByProvider($container))->provide(\stdClass::class));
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
}
