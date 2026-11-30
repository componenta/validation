<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\Regex;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleRegistrationTest extends TestCase
{
    public function testRuleNamesAreNormalizedAtRegistration(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withFactory(['  Choice  ', ' Pick '], static fn (array $values): In => new In($values));

        self::assertTrue((new Validator(['field' => $factory->createRule('pick("a","b")')]))->validate(['field' => 'b']));
        self::assertTrue($factory->has('choice'));
    }

    public function testDerivedFactoriesDoNotModifyPreviousRegistrationsOrRetainTheirOwners(): void
    {
        $original = new RuleFactory();
        $reference = \WeakReference::create($original);
        $extended = $original->withFactory('custom', static fn (array $arguments): In => new In($arguments));
        $aliased = $extended->withAlias('choice', 'custom');
        $replacement = $aliased->withFactory('custom', static fn (array $arguments): In => new In(['replacement']));

        self::assertFalse($original->has('custom'));
        self::assertFalse($extended->has('choice'));
        self::assertTrue($aliased->has('choice'));
        self::assertTrue(($aliased->createNamed('choice', ['original']))('original'));
        self::assertFalse(($replacement->createNamed('choice', ['original']))('original'));
        self::assertTrue(($replacement->createNamed('choice', ['original']))('replacement'));

        unset($original);
        self::assertNull($reference->get());
        self::assertTrue(($replacement->createRule('email'))('a@example.com'));
    }

    #[DataProvider('invalidNames')]
    public function testRegistrationRejectsNamesOutsideTheDeclarativeGrammar(string $name): void
    {
        $factory = new RuleFactory();
        $this->expectException(InvalidArgumentException::class);
        $factory->withFactory($name, static fn (): In => new In(['value']));
    }

    public static function invalidNames(): iterable
    {
        yield [''];
        yield ['1rule'];
        yield ['rule name'];
        yield ['rule:argument'];
        yield ['rule()'];
        yield ['rule|other'];
        yield ["\0rule"];
        yield ["rule\0"];
    }

    public function testAliasUsesOnlyTheSignatureOfItsCurrentRegistration(): void
    {
        $base = (new RuleFactory())->withAlias('whole', 'int');
        $strict = $base->createRule('whole(true)');
        self::assertTrue($strict(1));
        self::assertFalse($strict('1'));

        $derived = $base->withFactory('int', static function (array $arguments): In {
            self::assertSame(['custom'], $arguments);
            return new In($arguments);
        });
        foreach (['int', 'integer', 'whole'] as $name) {
            $rule = $derived->createRule($name . '("custom")');
            self::assertTrue($rule('custom'));
            self::assertFalse($rule(1));
        }

        foreach (['int', 'whole'] as $name) {
            try {
                $base->createRule($name . '("custom")');
                self::fail('A built-in signature accepted a non-boolean argument.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid argument 1 for int.', $exception->getMessage());
            }
        }
        self::assertTrue(($base->createNamed('whole', [true]))(1));
    }

    public function testInvalidAliasDoesNotChangeExistingRegistrations(): void
    {
        $factory = new RuleFactory();

        try {
            $factory = $factory->withFactory(['required', 'partial_alias', ' '], static fn (): In => new In(['other']));
            self::fail('The rule registration accepted an empty alias.');
        } catch (InvalidArgumentException) {
            self::assertFalse($factory->has('partial_alias'));
            $validator = new Validator(['field' => $factory->createRule('required')]);
            self::assertTrue($validator->validate(['field' => 'Ada']));
        }
    }

    #[DataProvider('regexRules')]
    public function testRegexAliasPreservesTheCompletePattern(string $name, string $pattern, string $accepted, string $rejected): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withAlias('pattern', 'regex');
        $validator = new Validator(['value' => $factory->createRule($name . '(' . json_encode($pattern, JSON_THROW_ON_ERROR) . ')')]);

        self::assertTrue($validator->validate(['value' => $accepted]));
        self::assertInstanceOf(Violations::class, $validator->validate(['value' => $rejected]));
    }

    public static function regexRules(): iterable
    {
        yield 'native quantifier comma' => ['regex', '~^[a-z]{1,3}$~', 'abc', 'abcd'];
        yield 'alias quantifier comma' => ['pattern', '~^[a-z]{1,3}$~', 'abc', 'abcd'];
        yield 'native alternation' => ['regex', '~^(red|blue)$~', 'blue', 'green'];
        yield 'alias alternation' => ['pattern', '~^(red|blue)$~', 'blue', 'green'];
    }

    #[DataProvider('pipePatterns')]
    public function testRegexAliasKeepsTheFollowingPipeRules(string $pattern): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withAlias('pattern', 'regex');
        $validator = new Validator([
            'value' => $factory->createRule('required | PATTERN(' . json_encode($pattern, JSON_THROW_ON_ERROR) . ') | length(3,3)'),
        ]);

        self::assertTrue($validator->validate(['value' => 'BAR']));
        foreach (['baz', 'longer', ''] as $rejected) {
            self::assertInstanceOf(Violations::class, $validator->validate(['value' => $rejected]));
        }
    }

    public static function pipePatterns(): iterable
    {
        yield 'slash delimiter' => ['/^(foo|bar|longer)$/i'];
        yield 'nested paired delimiter' => ['{^(fo{2}|bar|longer)$}i'];
        yield 'escaped delimiter' => ['~^(fo\~o|bar|longer)$~i'];
    }

    #[DataProvider('registeredRules')]
    public function testExplicitFactoryRegistrationDeterminesTheValidation(string $name, string $definition): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withAlias('pattern', 'regex');
        $factory = $factory->withFactory($name, static fn (array $arguments): Regex => new Regex('~^selected$~'));
        $validator = new Validator(['value' => $factory->createRule($definition)]);

        self::assertTrue($validator->validate(['value' => 'selected']));
        self::assertInstanceOf(Violations::class, $validator->validate(['value' => 'original']));
    }

    public static function registeredRules(): iterable
    {
        yield 'ordinary registration' => ['email', 'email'];
        yield 'regex registration' => ['regex', 'regex("~^original$~")'];
        yield 'regex registration through alias' => ['regex', 'pattern("~^original$~")'];
    }

    public function testOwnRegistrationTakesPriorityOverAnExistingRegexAlias(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withAlias('pattern', 'regex');
        $factory = $factory->withFactory('pattern', static fn (array $arguments): In => new In($arguments));
        $validator = new Validator(['value' => $factory->createRule('pattern("red","blue")')]);

        self::assertTrue($validator->validate(['value' => 'red']));
        self::assertTrue($validator->validate(['value' => 'blue']));
        self::assertInstanceOf(Violations::class, $validator->validate(['value' => 'green']));
    }

    public function testRegisteredRegexFactoryReceivesTheWholePatternAndKeepsItsException(): void
    {
        $failure = new DomainException('application regex factory failed');
        $factory = new RuleFactory();
        $factory = $factory->withAlias('pattern', 'regex');
        $factory = $factory->withFactory('regex', static function (array $arguments) use ($failure): never {
            self::assertSame(['~^(red|blue){1,3}$~'], $arguments);
            throw $failure;
        });

        foreach (['regex', 'pattern'] as $name) {
            $caught = null;
            try {
                $factory->createRule($name . '("~^(red|blue){1,3}$~")');
            } catch (DomainException $error) {
                $caught = $error;
            }
            self::assertSame($failure, $caught);
        }
    }

    public function testNamedAndDeclarativeNamesUseTheSameWhitespaceGrammar(): void
    {
        $base = new RuleFactory();
        $factory = $base->withFactory("\f CUSTOM-CHOICE \t", static fn (array $values): In => new In($values));
        $factory = $factory->withAlias("\v ALT \r", "\f custom-choice \n");

        self::assertTrue($factory->has("\fALT\n"));
        self::assertTrue(($factory->createNamed("\f ALT \r", ['x']))('x'));
        self::assertTrue(($factory->createRule("\f ALT (\"x\") \v"))('x'));
        self::assertFalse($base->has('alt'));

        foreach (["\0required", "required\0"] as $name) {
            self::assertFalse($factory->has($name));
            foreach ([
                fn () => $factory->createNamed($name),
                fn () => $factory->createRule($name),
                fn () => $factory->withAlias($name, 'required'),
                fn () => $factory->withAlias('new-alias', $name),
            ] as $create) {
                try {
                    $create();
                    self::fail('A NUL byte was silently removed from a rule name.');
                } catch (InvalidArgumentException) {
                    self::assertFalse($factory->has('new-alias'));
                }
            }
        }
        self::assertTrue(($factory->createNamed('required'))('value'));
    }

    public function testAliasesCannotSilentlyShadowCanonicalRules(): void
    {
        $base = new RuleFactory();
        foreach (['required', ' REQUIRED ', 'missing'] as $name) {
            try {
                $base->withAlias($name, 'missing');
                self::fail('Canonical name was accepted as an alias.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('conflicts with a canonical rule name', $exception->getMessage());
            }
        }
        self::assertInstanceOf(\Componenta\Validation\Rule\Required::class, $base->createRule('required'));
        self::assertInstanceOf(\Componenta\Validation\Rule\Missing::class, $base->createRule('missing'));

        $base = $base->withFactory('custom', static fn (array $arguments): In => new In($arguments));
        try {
            $base->withFactory(['different', 'CUSTOM'], static fn (array $arguments): In => new In($arguments));
            self::fail('An alias shadowed a registered custom rule.');
        } catch (InvalidArgumentException $exception) {
            self::assertFalse($base->has('different'));
            self::assertTrue(($base->createNamed('custom', ['kept']))('kept'));
        }

        // Repointing an actual alias remains supported and isolated.
        $alias = $base->withAlias('choice', 'required');
        $replacement = $alias->withAlias('choice', 'missing');
        self::assertInstanceOf(\Componenta\Validation\Rule\Required::class, $alias->createRule('choice'));
        self::assertInstanceOf(\Componenta\Validation\Rule\Missing::class, $replacement->createRule('choice'));
    }
}
