<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\ConfigKey;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\ValidationProviderFactory;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Factory\ValidatorFactoryInterface;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\ValidatableInterface;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ValidationProviderFactoryDto
{
    #[Validate('required')]
    public string $native;
}

final class ValidationProviderFactorySelfValidating implements ValidatableInterface
{
    public static function createValidator(ValidatorFactoryInterface $factory): ValidatorInterface
    {
        return $factory->createFrom(['self' => new Required()]);
    }
}

final class ValidationProviderFactoryContractTest extends TestCase
{
    public function testResolutionPrecedenceAndMapFallback(): void
    {
        $service = new Validator(['service' => new Required()]);
        $container = $this->container([
            ValidationProviderFactoryDto::class => 'validator.service',
            ValidationProviderFactorySelfValidating::class => 'validator.service',
            'unloaded-mapped-entry' => 'validator.service',
        ], ['validator.service' => $service]);

        $provider = (new ValidationProviderFactory([
            ValidationProviderFactoryDto::class => ['compiled' => 'required'],
            ValidationProviderFactorySelfValidating::class => ['compiled' => 'required'],
            'Unloaded\CompiledDto' => ['compiled' => 'required'],
        ]))($container);

        self::assertSame($service, $provider->provide(ValidationProviderFactoryDto::class));
        self::assertSame($service, $provider->provide('unloaded-mapped-entry'));
        $this->assertRequiredField($provider->provide(ValidationProviderFactorySelfValidating::class), 'self');
        $this->assertRequiredField($provider->provide('Unloaded\CompiledDto'), 'compiled');
        self::assertNull($provider->provide('missing-entry'));

        $withoutMapping = (new ValidationProviderFactory([
            ValidationProviderFactoryDto::class => ['compiled' => 'required'],
        ]))($this->container());
        $this->assertRequiredField($withoutMapping->provide(ValidationProviderFactoryDto::class), 'compiled');

        $native = (new ValidationProviderFactory())($this->container());
        $this->assertRequiredField($native->provide(ValidationProviderFactoryDto::class), 'native');
    }

    public function testMappedValidatorCanUseTheDtoClassAsItsServiceId(): void
    {
        $service = new Validator(['service' => new Required()]);
        $container = $this->container(
            [ValidationProviderFactoryDto::class => ValidationProviderFactoryDto::class],
            [ValidationProviderFactoryDto::class => $service],
        );

        $provider = (new ValidationProviderFactory())($container);
        self::assertSame($service, $provider->provide(ValidationProviderFactoryDto::class));
    }

    public function testFactoryOwnsCompiledDeclarationsAcrossProviderCreations(): void
    {
        $definition = 'required';
        $fields = ['compiled' => &$definition];
        $delegate = ValidatorInterface::class;
        $factory = new ValidationProviderFactory([
            ValidationProviderFactoryDto::class => &$fields,
            'Unloaded\DelegatedDto' => &$delegate,
        ]);

        $service = new Validator(['service' => new Required()]);
        $container = $this->container(overrides: [ValidatorInterface::class => $service]);
        $before = $factory($container);

        // Both a nested rule reference and an entire entry may be shared
        // with caller-owned configuration arrays.
        $definition = 'sometimes(required)';
        $fields = [];
        $delegate = \stdClass::class;

        foreach ([$before, $factory($container)] as $provider) {
            $this->assertRequiredField($provider->provide(ValidationProviderFactoryDto::class), 'compiled');
            self::assertSame($service, $provider->provide('Unloaded\DelegatedDto'));
        }
    }

    #[DataProvider('invalidMaps')]
    public function testInvalidMappingConfigurationCannotCreateAPartialProvider(array $map): void
    {
        $container = $this->container($map);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(ConfigKey::VALIDATORS_MAP . ' must map non-empty entry names to non-empty validator service IDs.');
        (new ValidationProviderFactory())($container);
    }

    public static function invalidMaps(): iterable
    {
        yield 'integer identifier' => [[1 => 'validator']];
        yield 'empty identifier' => [['' => 'validator']];
        yield 'whitespace identifier' => [[" \t" => 'validator']];
        yield 'null service' => [['entry' => null]];
        yield 'boolean service' => [['entry' => true]];
        yield 'integer service' => [['entry' => 1]];
        yield 'empty service' => [['entry' => '']];
        yield 'whitespace service' => [['entry' => " \n"]];
        yield 'valid then malformed' => [['valid' => 'validator', 'invalid' => []]];
    }

    #[DataProvider('invalidServices')]
    public function testInvalidRequiredServiceIsAConfigurationFailure(string $id, mixed $value): void
    {
        $container = $this->container(overrides: [$id => $value]);
        $this->expectException(InvalidContainerValueException::class);
        $this->expectExceptionMessage($id);
        (new ValidationProviderFactory())($container);
    }

    public static function invalidServices(): iterable
    {
        foreach ([ValidatorFactoryInterface::class, RuleFactoryInterface::class] as $id) {
            yield [$id, null];
            yield [$id, new \stdClass()];
        }
    }

    private function assertRequiredField(?ValidatorInterface $validator, string $field): void
    {
        self::assertNotNull($validator);
        self::assertTrue($validator->validate([$field => 'ok']));
        $result = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([[$field, [$field], 'validation.required', []]], RuleHarness::metadata($result));
    }

    private function container(array $map = [], array $overrides = []): ContainerValue
    {
        $rules = new RuleFactory();
        $container = new class implements ContainerInterface {
            public array $services = [];

            public function has(string $id): bool { return array_key_exists($id, $this->services); }

            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw new \LogicException('Unexpected service resolution: ' . $id);
                }
                return $this->services[$id];
            }
        };
        $services = new ContainerValue($container, new Config([ConfigKey::VALIDATORS_MAP => $map], new Environment([])));
        $container->services = array_replace([
            RuleFactoryInterface::class => $rules,
            ValidatorFactoryInterface::class => new ValidatorFactory($services, $rules),
        ], $overrides);
        return $services;
    }
}
