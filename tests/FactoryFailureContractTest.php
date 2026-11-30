<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TypeError;

final class FactoryFailureContractTest extends TestCase
{
    #[DataProvider('invalidRegistrations')]
    public function testMalformedRegistrationsDoNotChangeAnExistingFactory(array $names, string $message): void
    {
        $factory = new RuleFactory();
        $called = 0;
        try {
            $factory->withFactory($names, static function () use (&$called): RuleInterface {
                ++$called;
                return new Required();
            });
            self::fail('Invalid registration was accepted.');
        } catch (InvalidArgumentException $failure) {
            self::assertSame($message, $failure->getMessage());
        }
        self::assertSame(0, $called);
        self::assertInstanceOf(Required::class, $factory->createRule('required'));
        self::assertFalse($factory->has('custom'));
    }

    public static function invalidRegistrations(): iterable
    {
        yield 'empty name set' => [[], 'Rule name must be a non-empty string.'];
        yield 'non-string canonical name' => [[1], 'Rule name must be a valid identifier.'];
        yield 'non-string alias' => [['custom', null], 'Rule name must be a valid identifier.'];
    }

    public function testUnknownAliasTargetIsAnExplicitConfigurationError(): void
    {
        $factory = new RuleFactory();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown rule: "missing_rule"');
        $factory->withAlias('custom', 'missing_rule');
    }

    #[DataProvider('invalidResults')]
    public function testCustomFactoryMustReturnAnActualRule(mixed $value): void
    {
        $factory = (new RuleFactory())->withFactory('custom', static fn (array $arguments): mixed => $value);
        $this->expectException(TypeError::class);
        $this->expectExceptionMessage('A rule factory must return ' . RuleInterface::class . '.');
        $factory->createRule('custom()');
    }

    public static function invalidResults(): iterable
    {
        yield [null];
        yield [false];
        yield ['required'];
        yield [new \stdClass()];
    }

    public function testInvalidIteratorKeyDoesNotResolveItsRule(): void
    {
        $factory = (new RuleFactory())->withFactory('custom', static function (): never {
            throw new \LogicException('Invalid key reached a rule factory.');
        });
        $definitions = (static function (): iterable {
            yield false => 'custom';
        })();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule collection keys must be strings or integers.');
        $factory->createRules($definitions);
    }

    public function testInvalidDefinitionIsNotSilentlyCoerced(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule definition for field "value" must be a string or ' . RuleInterface::class . '; got int.');
        (new RuleFactory())->createRules(['value' => 42]);
    }

    public function testRuleCollectionRejectsUnsupportedIteratorKeys(): void
    {
        $definitions = (static function (): iterable {
            yield null => new Required();
        })();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule collection keys must be strings or integers.');
        new Rules($definitions);
    }

    public function testNamedArgumentsMustBeAListEvenForCustomFactories(): void
    {
        $factory = (new RuleFactory())->withFactory('custom', static function (): never {
            throw new \LogicException('Invalid argument list reached a custom factory.');
        });
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule arguments must be a positional list.');
        $factory->createNamed('custom', ['named' => 1]);
    }

    public function testFileWithMimeRestrictionsRequiresTheDetector(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The file rule requires a MIME detector when MIME types are configured.');
        (new RuleFactory())->createRule('file(null,"image/png")');
    }
}
