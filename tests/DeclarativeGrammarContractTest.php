<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeclarativeGrammarContractTest extends TestCase
{
    #[DataProvider('declarations')]
    public function testGroupsPreserveNestedCallsAndLiteralDelimiters(string $definition, array $accepted, array $rejected): void
    {
        $rule = (new RuleFactory())->createRule($definition);
        $path = FieldPath::fromString('value');
        foreach ([[$accepted, true], [$rejected, false]] as [$values, $expected]) {
            foreach ($values as $value) {
                $result = $rule->validate(FieldValue::present($path, $value), new RuleContext());
                self::assertSame($expected, $result === true, $definition);
                if (!$expected) {
                    self::assertInstanceOf(Violations::class, $result);
                }
            }
        }
    }

    public static function declarations(): iterable
    {
        yield 'call in conjunction' => [
            'allof(required,in("red|blue","a,b","x(y)"))',
            ['red|blue', 'a,b', 'x(y)'], ['red', ''],
        ];
        yield 'call in alternatives' => [
            'oneof(literal("a|b"),length(2,2))',
            ['a|b', 'xy'], ['a', 'abcd'],
        ];
        yield 'nested call pipe' => [
            'allof(required,nullable(oneof(literal("a|b"),literal("x"))))',
            ['a|b', 'x'], [null, 'y', ''],
        ];
        yield 'call followed by sibling' => [
            'allof(in("a|b","long"),length(3,3))',
            ['a|b'], ['long', 'a'],
        ];
        yield 'escaped quote and backslash' => [
            'allof(required,in("a\"|b","c\\\\|d"))',
            ['a"|b', 'c\|d'], ['a', 'c'],
        ];
        yield 'normalized rule names' => [
            ' ALL_OF ( REQUIRED , LENGTH ( 2,3 ) ) ',
            ['ab', 'abc'], ['', 'a', 'abcd'],
        ];
        yield 'regex alias grammar with a spaced name' => [
            'allof( REGEX ( "~^(red|blue)$~i" ), length(3,3))',
            ['RED'], ['blue', 'green'],
        ];
        yield 'literal parentheses are preserved' => [
            'allof(in("x(y)","z"),length(1,3))',
            ['z'], ['x(y)', 'other'],
        ];
    }

    public function testRegistrationAliasesAndQueriesNormalizeTheSameNames(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withFactory(['  Custom-Choice ', ' ChOICE '], static fn (array $arguments): RuleInterface => new In($arguments));
        $factory = $factory->withAlias('  ALT  ', ' CUSTOM-CHOICE ');
        foreach (['custom-choice', ' CUSTOM-CHOICE ', ' choice ', ' ALT '] as $name) {
            self::assertTrue($factory->has($name));
            self::assertTrue(($factory->createNamed($name, ['x']))('x'));
        }
        self::assertTrue(($factory->createRule(' ALT ("x","y")'))('y'));
        self::assertFalse($factory->has('unknown'));
    }

    public function testModifierPreservesOrderAndScopeAcrossMixedChildren(): void
    {
        $factory = new RuleFactory();
        $spy = new \stdClass();
        $spy->calls = [];
        foreach (['first', 'second', 'third'] as $name) {
            $factory = $factory->withFactory($name, static function () use ($spy, $name): RuleInterface {
                return new class($spy, $name) implements RuleInterface {
                    public function __construct(private readonly \stdClass $spy, public readonly string $name) {}
                    public function validate(FieldValue $field, RuleContext $context): true|Violations
                    {
                        $this->spy->calls[] = $this->name;
                        return true;
                    }
                };
            });
        }
        $rule = $factory->createRule('allof(first,nullable(second()|third))');
        $field = FieldPath::fromString('value');
        self::assertTrue($rule->validate(FieldValue::present($field, null), new RuleContext()));
        self::assertSame(['first'], $spy->calls);
        $spy->calls = [];
        self::assertTrue($rule->validate(FieldValue::present($field, 'x'), new RuleContext()));
        self::assertSame(['first', 'second', 'third'], $spy->calls);
    }

    #[DataProvider('invalidDeclarations')]
    public function testMalformedExpressionsCannotSilentlyDropRules(string $definition): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function invalidDeclarations(): iterable
    {
        yield ['allof(required,in("a|b"'];
        yield ['allof(required,in("a|b"))|'];
        yield ['allof(required||in("a|b"))'];
        yield ['allof(required,in("a|b")))'];
        yield ['allof(required,in("a\q|b"))'];
        yield ['allof(exclude_if("flag",true))'];
        yield ['allof(exclude_if("",true,required))'];
        yield ['allof(exclude_if("flag",true,false,required))'];
    }
}
