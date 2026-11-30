<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\Length;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleDefinitionParserTest extends TestCase
{
    #[DataProvider('definitions')]
    public function testCallGrammarMatchesProgrammaticRules(string $definition, RuleInterface $rule, array $cases): void
    {
        $factory = new RuleFactory();
        $actual = new Validator(['value' => $factory->createRule($definition)]);
        $control = new Validator(['value' => $rule]);
        foreach ($cases as $data) {
            $expected = $control->validate($data);
            $result = $actual->validate($data);
            if ($expected === true) {
                self::assertTrue($result);
            } else {
                self::assertInstanceOf(Violations::class, $result);
                self::assertSame(RuleHarness::metadata($expected), RuleHarness::metadata($result));
            }
        }
    }

    public static function definitions(): iterable
    {
        yield 'typed literals' => ['in("001",1,true,null)', new In(['001', 1, true, null]), [
            ['value' => '001'], ['value' => 1], ['value' => true], ['value' => null], ['value' => '1'], ['value' => false], [],
        ]];
        yield 'scoped wrapper' => ['required|nullable(email)', new AllOf(new Required(), new Nullable(new Email())), [
            [], ['value' => null], ['value' => 'a@example.com'], ['value' => 'bad'],
        ]];
        yield 'nested pipe and parameters' => ['nullable(allof(email,length(1,255)))', new Nullable(new AllOf(new Email(), new Length(1, 255))), [
            ['value' => null], ['value' => 'a@example.com'], ['value' => 'bad'], [],
        ]];
        yield 'typed condition string' => ['when("mode","001",required,email)', When::forField('mode', '001', new Required(), new Email()), [
            ['mode' => '001'], ['mode' => '001', 'value' => 'x'], ['mode' => 1, 'value' => 'x'], ['mode' => 1, 'value' => 'a@example.com'],
        ]];
        yield 'exact length' => ['length(null,null,3)', new Length(exact: 3), [['value' => 'abc'], ['value' => 'a'], []]];
    }

    public function testNestedGroupsAndQuotedDelimiters(): void
    {
        $factory = new RuleFactory();
        $validator = new Validator(['value' => $factory->createRule('arrayof(oneof(in("a,b|c","a(b)","a\"b"),regex("~^(red|blue){1,3}$~"))|length(1,20))')]);
        self::assertTrue($validator->validate(['value' => ['a,b|c', 'a(b)', 'a"b', 'redblue']]));
        self::assertInstanceOf(Violations::class, $validator->validate(['value' => ['a,b|c', 'green']]));
    }

    public function testCustomFactoryReceivesTypedArgumentsAndNestedRules(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withFactory(['capture', 'example'], static function (array $args): RuleInterface {
            self::assertSame(['001', 1, false, null], array_slice($args, 0, 4));
            self::assertInstanceOf(Email::class, $args[4]);
            return $args[4];
        });
        self::assertInstanceOf(Email::class, $factory->createRule('example("001",1,false,null,email)'));
        self::assertInstanceOf(Email::class, $factory->createNamed('capture', ['001', 1, false, null, new Email()]));
    }

    #[DataProvider('invalidDefinitions')]
    public function testInvalidDefinitionsFailInsteadOfDroppingConstraints(string $definition): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function invalidDefinitions(): iterable
    {
        foreach ([
            'required|', '|required', 'required||email', 'required:ignored',
            'length("garbage",3)', 'length(1.5,3)', 'int("maybe")',
            'oneof(email,,url)', 'arrayof()', 'nullable()', 'sometimes()',
            'arrayof(email,required)', 'oneof()', 'required(1)', 'length(true,3)',
            'length(1,2,3,4)', 'length(1,2,)', 'length(1,2', 'length(1,2))',
            'length(1,2)|', 'length(1,2)||email', 'in("unterminated)',
            'in("bad\q")', 'in(1e999)', 'in(1e-999)', 'in(92233720368547758080)',
            'in(0.100000000000000000001)', 'in(email)', 'required_if("mode")',
            'exclude_if("mode",true)', 'when("mode",true)', 'when("mode",true,"required")',
            'nullable(email)|required:ignored',
        ] as $definition) {
            yield [$definition];
        }
    }

    public function testConditionValuesAreNotReinterpreted(): void
    {
        $factory = new RuleFactory();
        $validator = new Validator(['value' => $factory->createRule('required_if("mode","true")')]);
        self::assertTrue($validator->validate(['mode' => true]));
        self::assertInstanceOf(Violations::class, $validator->validate(['mode' => 'true']));

        $validator = new Validator(['value' => $factory->createRule('required_if("mode",null)')]);
        self::assertTrue($validator->validate([]));
        self::assertInstanceOf(Violations::class, $validator->validate(['mode' => null]));
    }

    public function testSyntaxIsValidatedBeforeCallingCustomFactories(): void
    {
        $factory = new RuleFactory();
        $calls = 0;
        $factory = $factory->withFactory('observe', static function () use (&$calls): RuleInterface {
            ++$calls;
            return new Required();
        });
        try {
            $factory->createRule('observe()|oneof(email,)');
            self::fail('Invalid trailing syntax was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, $calls);
        }
    }

    #[DataProvider('nestedDefinitions')]
    public function testNestedCallsEnforceTheSameNestingBoundary(string $accepted, string $rejected): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule($accepted);
        self::assertInstanceOf(RuleInterface::class, $rule);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule nesting limit exceeded.');
        $factory->createRule($rejected);
    }

    public static function nestedDefinitions(): iterable
    {
        yield 'call syntax' => [
            str_repeat('arrayof(', 64) . 'required' . str_repeat(')', 64),
            str_repeat('arrayof(', 65) . 'required' . str_repeat(')', 65),
        ];
        yield 'nested nullable calls' => [
            str_repeat('nullable(', 64) . 'email' . str_repeat(')', 64),
            str_repeat('nullable(', 65) . 'email' . str_repeat(')', 65),
        ];
        yield 'mixed nested calls' => [
            str_repeat('arrayof(', 32) . str_repeat('nullable(', 32) . 'required' . str_repeat(')', 64),
            str_repeat('arrayof(', 32) . str_repeat('nullable(', 33) . 'required' . str_repeat(')', 65),
        ];
    }

    public function testExplicitEmptyElseBranchIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule('when("enabled",true,required,)');
    }

    #[DataProvider('removedDefinitions')]
    public function testRemovedSyntaxIsRejected(string $definition): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function removedDefinitions(): iterable
    {
        yield ['length:1,3'];
        yield ['nullable|email'];
        yield ['required|sometimes|email'];
        yield ['oneof:email,url'];
        yield ['exclude_if:draft,true|required'];
        yield ['allof:required|in("a,b")'];
        yield ['int:strict'];
        yield ['file:0'];
        yield ['required_if:other,true'];
        yield ['when:enabled:true,required,email'];
        yield ['in:001,1'];
        yield ["required\0"];
    }

    #[DataProvider('malformedSyntax')]
    public function testMalformedSyntaxReportsTheByteAndDoesNotInvokeFactories(string $definition, string $message): void
    {
        $calls = 0;
        $factory = (new RuleFactory())->withFactory('capture', static function () use (&$calls): RuleInterface {
            ++$calls;
            return new Required();
        });
        try {
            $factory->createRule($definition);
            self::fail('Malformed definition was accepted.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($message, $exception->getMessage());
            self::assertSame(0, $calls);
        }
    }

    public static function malformedSyntax(): iterable
    {
        yield 'blank' => [" \f\t", 'Rule definition cannot be empty.'];
        yield 'invalid numeric token' => ['capture(+)', 'Invalid number literal. At byte 8.'];
        yield 'unterminated quote' => ['capture("abc', 'Unterminated string literal. At byte 12.'];
        yield 'invalid JSON escape' => ['capture("x\q")', 'Invalid string literal. At byte 13.'];
        yield 'unexpected colon' => ['capture:1', 'Unexpected token. At byte 7.'];
        yield 'unexpected close' => ['capture())', 'Unexpected token. At byte 9.'];
        yield 'unrepresentable number' => ['capture(1e999)', 'Number cannot be represented exactly; quote exact decimal bounds. At byte 13.'];
    }
}
