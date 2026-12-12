<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ValidatorFactoryTest extends TestCase
{
    public function testCreateFromBuildsValidatorFromStringRules(): void
    {
        $factory = new ValidatorFactory(TestContainer::value());

        $validator = $factory->createFrom([
            'email' => 'required|email',
        ]);

        self::assertInstanceOf(Validator::class, $validator);
        self::assertTrue($validator->validate(['email' => 'user@example.com']));
        self::assertInstanceOf(
            Violations::class,
            $validator->validate(['email' => 'bad']),
        );
    }

    public function testCreateResolvesValidatorFromContainer(): void
    {
        $validator = new Validator(['email' => (new RuleFactory())->createRule('email')]);
        $factory = new ValidatorFactory(TestContainer::value(['validator.email' => $validator]));

        self::assertSame($validator, $factory->create('validator.email'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidServices')]
    public function testConfiguredServiceMustImplementValidatorContract(mixed $value): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with('validator.email')->willReturn($value);

        $factory = new ValidatorFactory(new ContainerValue($container, new Config([], new Environment([]))));
        try {
            $factory->create('validator.email');
            self::fail('An incompatible validator service was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame(
                'Validator service "validator.email" must implement ' . \Componenta\Validation\ValidatorInterface::class . '.',
                $exception->getMessage(),
            );
            self::assertInstanceOf(InvalidContainerValueException::class, $exception->getPrevious());
        }
    }

    public static function invalidServices(): iterable
    {
        yield 'null' => [null];
        yield 'scalar' => [true];
        yield 'unrelated object' => [new \stdClass()];
    }

    public function testContainerFailureIsPropagatedUnchanged(): void
    {
        $failure = new \RuntimeException('Service failed.');
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with('validator.email')->willThrowException($failure);
        $factory = new ValidatorFactory(new ContainerValue($container, new Config([], new Environment([]))));
        try {
            $factory->create('validator.email');
            self::fail('Container exception was swallowed.');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }
}
