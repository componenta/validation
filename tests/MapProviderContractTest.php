<?php
declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Factory\ValidatorFactoryInterface;
use Componenta\Validation\Provider\MapValidationProvider;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Container\ContainerInterface;

final class MapProviderContractTest extends TestCase
{
    #[DataProvider('invalidMaps')]
    public function testMalformedMapsAreRejectedBeforeAnyServiceResolution(array $map): void
    {
        $validators = $this->createMock(ValidatorFactoryInterface::class);
        $validators->expects(self::never())->method('create');
        $validators->expects(self::never())->method('createFrom');
        self::assertFalse(MapValidationProvider::validMap($map));
        $this->expectException(\InvalidArgumentException::class);
        new MapValidationProvider($map, $validators, new RuleFactory());
    }

    public static function invalidMaps(): iterable
    {
        yield 'integer class key' => [[1 => 'required']];
        yield 'empty class key' => [['' => 'required']];
        yield 'only namespace separators' => [['\\' => 'required']];
        yield 'case-insensitive duplicate' => [['Example\Dto' => [], '\EXAMPLE\DTO' => []]];
        yield 'empty field path' => [['Example\Dto' => ['' => 'required']]];
        yield 'nonstring field definition' => [['Example\Dto' => ['field' => true]]];
        yield 'empty service' => [['Example\Dto' => ' ']];
        yield 'nonstring service' => [['Example\Dto' => 42]];
    }

    public function testEmptyDefinitionAndInvalidServiceAreNotResolved(): void
    {
        $validators = $this->createMock(ValidatorFactoryInterface::class);
        $validators->expects(self::never())->method('create');
        $validators->expects(self::never())->method('createFrom');
        $provider = new MapValidationProvider([
            'Example\EmptyDto' => [],
            'Example\ServiceDto' => \stdClass::class,
        ], $validators, new RuleFactory());

        self::assertFalse(MapValidationProvider::validMap(null));
        self::assertNull($provider->provide('Example\EmptyDto'));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must reference a class or interface implementing');
        $provider->provide('Example\ServiceDto');
    }

    public function testMapMissIsDelegatedToTheNextProviderWithoutReflection(): void
    {
        $container = new class implements ContainerInterface {
            public function has(string $id): bool { return false; }
            public function get(string $id): mixed { throw new \LogicException($id); }
        };
        $rules = new RuleFactory();
        $rules = $rules->withFactory('application_required', static fn () => new Required());
        $provider = new MapValidationProvider([], new ValidatorFactory($container, $rules), $rules);

        self::assertNull($provider->provide(ApplicationRulesDto::class));
    }

    public function testUsesTheInjectedRuleFactoryLikeTheAttributeProvider(): void
    {
        $container = new class implements ContainerInterface {
            public function has(string $id): bool { return false; }
            public function get(string $id): mixed { throw new \LogicException($id); }
        };
        $rules = new RuleFactory();
        $rules = $rules->withFactory('application_required', static fn () => new Required());
        $validators = new ValidatorFactory($container);
        $providers = [
            new \Componenta\Validation\Provider\AttributeValidationProvider($validators, $rules),
            new MapValidationProvider([ApplicationRulesDto::class => ['name' => 'application_required']], $validators, $rules),
        ];
        foreach ($providers as $provider) {
            $validator = $provider->provide(ApplicationRulesDto::class);
            self::assertTrue($validator->validate(['name' => 'Ada']));
            self::assertSame('validation.required', $validator->validate([])->groupByPath()['name'][0]->messageId);
        }
    }

    public function testMapKeepsTheDefinitionValidatedByTheConstructor(): void
    {
        $definition = 'required';
        $rules = new RuleFactory();
        $validators = $this->createStub(ValidatorFactoryInterface::class);
        $validators->method('createFrom')->willReturnCallback(static fn (array $fields): Validator => new Validator($fields));
        $provider = new MapValidationProvider([
            ApplicationRulesDto::class => ['name' => &$definition],
        ], $validators, $rules);
        $definition = 'nullable';

        $validator = $provider->provide(ApplicationRulesDto::class);

        self::assertNotNull($validator);
        $errors = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(['name'], array_keys($errors->groupByPath()));
    }

    public function testProvidesRulesAndValidatorServicesWithoutLoadingDtoClasses(): void
    {
        $service = new Validator(['token' => new Required()]);
        $container = new class($service) implements ContainerInterface {
            public function __construct(private ValidatorInterface $service) {}
            public function has(string $id): bool { return $id === ValidatorInterface::class; }
            public function get(string $id): mixed
            {
                if (!$this->has($id)) { throw new \LogicException($id); }
                return $this->service;
            }
        };
        $rules = new RuleFactory();
        $provider = new MapValidationProvider([
            'Unloaded\RegistrationDto' => ['email' => 'required|email', 'age' => 'required|int'],
            'Unloaded\ServiceDto' => ValidatorInterface::class,
        ], new ValidatorFactory($container, $rules), $rules);

        $validator = $provider->provide('\UNLOADED\RegistrationDto');
        self::assertTrue($validator->validate(['email' => 'user@example.com', 'age' => 25]));
        self::assertSame(['email', 'age'], array_keys($validator->validate([])->groupByPath()));
        self::assertSame($service, $provider->provide('Unloaded\ServiceDto'));
        self::assertSame($service, $provider->provide('Unloaded\ServiceDto'));
        self::assertNull($provider->provide('Unloaded\EmptyDto'));
    }
}

final class ApplicationRulesDto
{
    #[\Componenta\Validation\Attribute\Validate('application_required')]
    public string $name;
}
