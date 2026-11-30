<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleFactoryTest extends TestCase
{
    public function testCreatesSingleRuleFromStringDefinition(): void
    {
        $factory = new RuleFactory();

        self::assertInstanceOf(Email::class, $factory->createRule('email'));
    }

    public function testPipeSeparatedRulesAreComposedWithAllOf(): void
    {
        $factory = new RuleFactory();

        $rule = $factory->createRule('required|email|length(5,255)');
        self::assertInstanceOf(AllOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com'));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, 'bad'));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, ''));
    }

    public function testRegexAlternationInsideAPipeCompositionPreservesThePattern(): void
    {
        $validator = new \Componenta\Validation\Validator([
            'name' => (new RuleFactory())->createRule('required | regex("/^(foo|bar|longer)$/i") | length(3,3)'),
        ]);

        self::assertTrue($validator->validate(['name' => 'foo']));
        self::assertTrue($validator->validate(['name' => 'BAR']));
        self::assertInstanceOf(Violations::class, $validator->validate(['name' => 'baz']));
        self::assertInstanceOf(Violations::class, $validator->validate(['name' => 'longer']));
        self::assertInstanceOf(Violations::class, $validator->validate(['name' => '']));
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('delimitedPatterns')]
    public function testDelimitedRegexKeepsFollowingPipeRules(string $pattern): void
    {
        $validator = new \Componenta\Validation\Validator([
            'name' => (new RuleFactory())->createRule('required|regex(' . json_encode($pattern, JSON_THROW_ON_ERROR) . ')|length(3,3)'),
        ]);

        self::assertTrue($validator->validate(['name' => 'foo']));
        self::assertTrue($validator->validate(['name' => 'BAR']));
        self::assertInstanceOf(Violations::class, $validator->validate(['name' => 'baz']));
        self::assertInstanceOf(Violations::class, $validator->validate(['name' => 'longer']));
    }

    public static function delimitedPatterns(): iterable
    {
        yield 'slash' => ['/^(foo|bar|longer)$/i'];
        yield 'braces' => ['{^(foo|bar|longer)$}i'];
        yield 'parentheses' => ['(^(foo|bar|longer)$)i'];
        yield 'brackets' => ['[^(foo|bar|longer)$]i'];
        yield 'angles' => ['<^(foo|bar|longer)$>i'];
        yield 'nested braces' => ['{^(fo{2}|bar|longer)$}i'];
        yield 'leading pattern whitespace' => [' /^(foo|bar|longer)$/i'];
    }

    public function testNullablePipeRulesValidateOnlyNonNullValues(): void
    {
        $factory = new RuleFactory();

        $rule = $factory->createRule('nullable(email)');
        self::assertInstanceOf(Nullable::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, null));
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com'));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, 'bad'));
    }

    public function testSimpleCompositeRulesAcceptCommaSyntax(): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule('oneof(email,url)');

        self::assertInstanceOf(OneOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'https://example.com'));
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com'));
    }

    public function testParameterizedAlternativesUseExplicitArguments(): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule('oneof(email,length(2,100))');

        self::assertInstanceOf(OneOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'ok'));
    }

    public function testCustomRulesCanBeRegisteredAndAliased(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withFactory(['starts_with', 'prefix'], static fn (array $params): RuleInterface => new class ((string) $params[0]) implements RuleInterface {
            public string $name {
                get => 'starts_with';
            }

            public function __construct(private readonly string $prefix) {}

            public function __invoke(mixed $value): bool
            {
                return is_string($value) && str_starts_with($value, $this->prefix);
            }

            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                return $this($field->value) ? true : new \Componenta\Validation\Error\Violations(new \Componenta\Validation\Error\Violation($field->path, 'validation.invalid'));
            }
        });

        self::assertTrue(RuleHarness::validate($factory->createRule('prefix("usr_")'), 'usr_123'));
        self::assertInstanceOf(
            Violations::class,
            RuleHarness::validate($factory->createRule('prefix("usr_")'), 'admin_123'),
        );
    }

    public function testUnknownRuleThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown rule: "missing_rule"');

        (new RuleFactory())->createRule('missing_rule');
    }

    public function testCreateRulesKeepsRuleInstancesAndParsesStrings(): void
    {
        $factory = new RuleFactory();
        $required = new Required();

        $rules = $factory->createRules([
            'name' => $required,
            'email' => 'email',
        ]);

        self::assertInstanceOf(Rules::class, $rules);
        self::assertSame($required, $rules->get('name'));
        self::assertInstanceOf(Email::class, $rules->get('email'));
        self::assertSame(['name', 'email'], array_keys($rules->toArray()));
        self::assertSame($rules, $factory->createRules($rules));
    }

    public function testCreateRulesConsumesAOneShotSourceAndRetainsNativeKeyIdentity(): void
    {
        $required = new Required();
        $email = new Email();
        $calls = 0;
        $factory = (new RuleFactory())->withFactory('observe', static function (array $arguments) use (&$calls): RuleInterface {
            ++$calls;
            self::assertSame(['value'], $arguments);
            return new Required();
        });
        $definitions = (static function () use ($required, $email): iterable {
            yield '1' => $required;
            yield '01' => 'observe("value")';
            yield 1 => $email;
        })();
        $rules = $factory->createRules($definitions);
        self::assertSame(1, $calls);
        self::assertSame([1, '01'], array_keys($rules->toArray()));
        self::assertSame($email, $rules->get('1'));
        self::assertInstanceOf(Required::class, $rules->get('01'));
        self::assertSame($rules, $factory->createRules($rules));
        self::assertSame(1, $calls);
    }

    public function testUnavailableServicesHaveActionableDiagnosticsWithoutRegisteringRules(): void
    {
        $factory = new RuleFactory();
        foreach ([
            ['password', [], 'The password rule requires a configured password validator.'],
            ['mime_type', ['text/plain'], 'The mime_type rule requires a configured MIME detector.'],
        ] as [$name, $arguments, $message]) {
            self::assertFalse($factory->has($name));
            $definition = $arguments === [] ? $name : $name . '(' . implode(',', array_map(static fn ($value) => json_encode($value, JSON_THROW_ON_ERROR), $arguments)) . ')';
            foreach ([
                static fn () => $factory->createRule($definition),
                static fn () => $factory->createNamed($name, $arguments),
            ] as $create) {
                try {
                    $create();
                    self::fail('Unavailable rule was constructed: ' . $name);
                } catch (\InvalidArgumentException $e) {
                    self::assertSame($message, $e->getMessage());
                }
            }
        }
    }

}
