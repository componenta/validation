<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Factory\ValidatorFactoryInterface;
use Componenta\Validation\Provider\CompositeValidationProvider;
use Componenta\Validation\Provider\ValidatableProvider;
use Componenta\Validation\Provider\ValidationProviderInterface;
use Componenta\Validation\ValidatableInterface;
use Componenta\Validation\ValidatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

interface AbstractValidatableEntry extends ValidatableInterface {}

abstract class UnimplementedValidatableEntry implements ValidatableInterface {}

abstract class ImplementedValidatableEntry implements ValidatableInterface
{
    public static function createValidator(ValidatorFactoryInterface $factory): ValidatorInterface
    {
        return $factory->create(ProviderResolutionValidator::class);
    }
}

final class ConcreteValidatableEntry extends ImplementedValidatableEntry {}

interface ProviderResolutionValidator extends ValidatorInterface {}

final class ValidatableProviderBoundaryTest extends TestCase
{
    #[DataProvider('nonExecutableEntries')]
    public function testNonExecutableEntriesAllowTheNextProvider(string $entry): void
    {
        $factory = $this->createMock(ValidatorFactoryInterface::class);
        $factory->expects(self::never())->method('create');
        $factory->expects(self::never())->method('createFrom');
        $provider = new ValidatableProvider($factory);
        self::assertNull($provider->provide($entry));

        $validator = $this->createStub(ValidatorInterface::class);
        $fallback = $this->createMock(ValidationProviderInterface::class);
        $fallback->expects(self::once())->method('provide')->with($entry)->willReturn($validator);
        self::assertSame($validator, (new CompositeValidationProvider($provider, $fallback))->provide($entry));
    }

    public static function nonExecutableEntries(): iterable
    {
        yield 'interface' => [AbstractValidatableEntry::class];
        yield 'abstract factory' => [UnimplementedValidatableEntry::class];
        yield 'base interface' => [ValidatableInterface::class];
        yield 'unrelated class' => [\stdClass::class];
        yield 'unknown entry' => ['unknown-validation-entry'];
    }

    #[DataProvider('executableEntries')]
    public function testConcreteStaticFactoriesRemainUsable(string $entry): void
    {
        $validator = $this->createStub(ProviderResolutionValidator::class);
        $factory = $this->createMock(ValidatorFactoryInterface::class);
        $factory->expects(self::once())->method('create')->with(ProviderResolutionValidator::class)->willReturn($validator);
        self::assertSame($validator, (new ValidatableProvider($factory))->provide($entry));
    }

    public static function executableEntries(): iterable
    {
        yield 'implemented abstract class' => [ImplementedValidatableEntry::class];
        yield 'inherited implementation' => [ConcreteValidatableEntry::class];
    }
}
