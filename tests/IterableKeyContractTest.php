<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IterableKeyContractTest extends TestCase
{
    #[DataProvider('invalidKeys')]
    public function testInvalidInputKeysFailBeforeRuleExecution(mixed $key): void
    {
        $rule = new class implements RuleInterface {
            public string $name { get => 'guard'; }
            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                throw new \LogicException('No rule may execute for malformed input keys.');
            }
        };

        $data = (static function () use ($key): iterable {
            yield 'value' => 1;
            yield $key => 2;
            throw new \LogicException('An invalid key must stop iteration immediately.');
        })();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation input keys must be strings or integers.');
        (new Validator(['value' => $rule]))->validate($data);
    }

    #[DataProvider('invalidKeys')]
    public function testInvalidRuleKeysAreConfigurationErrors(mixed $key): void
    {
        $rules = (static function () use ($key): iterable {
            yield $key => new Required();
            throw new \LogicException('An invalid key must stop iteration immediately.');
        })();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule collection keys must be strings or integers.');
        new Rules($rules);
    }

    #[DataProvider('invalidKeys')]
    public function testFactoryRejectsInvalidDefinitionKeysBeforeCreatingTheRule(mixed $key): void
    {
        $factory = (new RuleFactory())->withFactory('observe', static function (): never {
            throw new \LogicException('A malformed key must not reach the rule factory.');
        });
        $definitions = (static function () use ($key): iterable {
            yield $key => 'observe';
            throw new \LogicException('An invalid key must stop iteration immediately.');
        })();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule collection keys must be strings or integers.');
        $factory->createRules($definitions);
    }

    public static function invalidKeys(): iterable
    {
        yield 'null' => [null];
        yield 'false' => [false];
        yield 'true' => [true];
        yield 'fraction' => [1.5];
        yield 'array' => [[]];
        yield 'object' => [new \stdClass()];
    }

    public function testNestedIterableUsesTheSameKeyContract(): void
    {
        $child = (static function (): iterable {
            yield false => 'not a field name';
        })();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation input keys must be strings or integers.');
        new RuleContext(['child' => $child]);
    }

    public function testValidKeysRetainNativeArrayIdentityAndLastValueWins(): void
    {
        $data = (static function (): iterable {
            yield '1' => 'first';
            yield '01' => 'leading zero';
            yield 1 => 'last';
            yield '' => 'empty field name';
            yield -1 => 'negative';
        })();
        $context = new RuleContext($data);
        self::assertSame([1 => 'last', '01' => 'leading zero', '' => 'empty field name', -1 => 'negative'], $context->data);
        self::assertSame('last', $context->resolve('1')->value);
        self::assertSame('leading zero', $context->resolve('01')->value);

        $first = new Required();
        $second = new Required();
        $rules = new Rules((static function () use ($first, $second): iterable {
            yield '1' => $first;
            yield '01' => $first;
            yield 1 => $second;
        })());
        self::assertSame([1 => $second, '01' => $first], $rules->toArray());
    }
}
