<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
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

        $rule = $factory->createRule('required|email|length:5,255');
        $context = new Context();

        self::assertInstanceOf(AllOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com', $context));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($rule, 'bad', $context));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($rule, '', $context));
    }

    public function testRegexAlternationInsideAPipeCompositionPreservesThePattern(): void
    {
        $validator = new \Componenta\Validation\Validator([
            'name' => (new RuleFactory())->createRule('required | regex:/^(foo|bar|longer)$/i | length:3,3'),
        ]);

        self::assertTrue($validator->validate(['name' => 'foo']));
        self::assertTrue($validator->validate(['name' => 'BAR']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['name' => 'baz']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['name' => 'longer']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['name' => '']));
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('delimitedPatterns')]
    public function testDelimitedRegexKeepsFollowingPipeRules(string $pattern): void
    {
        $validator = new \Componenta\Validation\Validator([
            'name' => (new RuleFactory())->createRule('required|regex:' . $pattern . '|length:3,3'),
        ]);

        self::assertTrue($validator->validate(['name' => 'foo']));
        self::assertTrue($validator->validate(['name' => 'BAR']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['name' => 'baz']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['name' => 'longer']));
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

        $rule = $factory->createRule('nullable|email');
        $context = new Context();

        self::assertInstanceOf(Nullable::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, null, $context));
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com', $context));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($rule, 'bad', $context));
    }

    public function testSimpleCompositeRulesAcceptCommaSyntax(): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule('oneof:email,url');

        self::assertInstanceOf(OneOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'https://example.com', new Context()));
        self::assertTrue(RuleHarness::validate($rule, 'user@example.com', new Context()));
    }

    public function testParameterizedCompositeRulesUsePipeSyntax(): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule('oneof:email|length:2,100');

        self::assertInstanceOf(OneOf::class, $rule);
        self::assertTrue(RuleHarness::validate($rule, 'ok', new Context()));
    }

    public function testCustomRulesCanBeRegisteredAndAliased(): void
    {
        $factory = new RuleFactory();
        $factory->register(['starts_with', 'prefix'], static fn (array $params): RuleInterface => new class ((string) $params[0]) implements RuleInterface {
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

        $context = new Context();

        self::assertTrue(RuleHarness::validate($factory->createRule('prefix:usr_'), 'usr_123', $context));
        self::assertInstanceOf(
            ErrorMessageCollectorInterface::class,
            RuleHarness::validate($factory->createRule('prefix:usr_'), 'admin_123', $context),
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

        self::assertSame($required, $rules['name']);
        self::assertInstanceOf(Email::class, $rules['email']);
    }

    public function testUnavailableServicesHaveActionableDiagnosticsWithoutRegisteringRules(): void
    {
        $factory = new RuleFactory();
        foreach ([
            ['password', [], 'The password rule requires a configured password validator.'],
            ['mime_type', ['text/plain'], 'The mime_type rule requires a configured MIME detector.'],
        ] as [$name, $arguments, $message]) {
            self::assertFalse($factory->has($name));
            $definition = $arguments === [] ? $name : $name . ':' . implode(',', $arguments);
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
