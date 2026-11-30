<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\IsNull;
use Componenta\Validation\Rule\Missing;
use Componenta\Validation\Rule\NotNull;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Present;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Sequential;
use Componenta\Validation\Rule\Sometimes;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModifierContractTest extends TestCase
{
    #[DataProvider('presenceCases')]
    public function testPresenceSemantics(RuleInterface $rule, array $accepted, array $rejected): void
    {
        $validator = new Validator(['value' => $rule]);
        foreach ($accepted as $data) {
            self::assertTrue($validator->validate($data));
        }
        foreach ($rejected as $data) {
            self::assertInstanceOf(Violations::class, $validator->validate($data));
        }
    }

    public static function presenceCases(): iterable
    {
        yield 'present accepts every existing value' => [new Present(), [['value' => null], ['value' => false], ['value' => ''], ['value' => 0]], [[]]];
        yield 'missing only accepts absence' => [new Missing(), [[]], [['value' => null], ['value' => false], ['value' => '']]];
        yield 'null is not absent' => [new IsNull(), [['value' => null]], [[], ['value' => false], ['value' => 0]]];
        yield 'not null requires presence' => [new NotNull(), [['value' => false], ['value' => ''], ['value' => 0]], [[], ['value' => null]]];
        yield 'nullable' => [new Nullable(new Email()), [['value' => null], ['value' => 'a@example.com']], [[], ['value' => 'bad']]];
        yield 'sometimes' => [new Sometimes(new Email()), [[], ['value' => 'a@example.com']], [['value' => null], ['value' => 'bad']]];
        yield 'both modifiers' => [new Sometimes(new Nullable(new Email())), [[], ['value' => null], ['value' => 'a@example.com']], [['value' => 'bad']]];
        yield 'required sibling is not bypassed' => [new AllOf(new Required(), new Nullable(new Email())), [['value' => 'a@example.com']], [[], ['value' => null], ['value' => 'bad']]];
        yield 'nested wrapper scope' => [new AllOf(new Nullable(new Email()), new Required()), [['value' => 'a@example.com']], [[], ['value' => null]]];
        yield 'explicit OR skip' => [new OneOf(new Sometimes(new Email()), new IsNull()), [[], ['value' => null], ['value' => 'a@example.com']], [['value' => 'bad']]];
        yield 'typed sibling and wrapper' => [(new RuleFactory())->createRule('required|nullable(email)'), [['value' => 'a@example.com']], [[], ['value' => null]]];
        yield 'typed nullable wrapper' => [(new RuleFactory())->createRule('nullable(email)'), [['value' => null], ['value' => 'a@example.com']], [[], ['value' => 'bad']]];
    }

    public function testSkippedChildrenAreNotExecutedAndUnwrappedSiblingsStillRun(): void
    {
        $spy = new class implements RuleInterface {
            public string $name = 'spy';
            public int $calls = 0;
            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                ++$this->calls;
                return new Violations(new \Componenta\Validation\Error\Violation($field->path, 'validation.invalid'));
            }
        };
        $path = FieldPath::fromString('value');
        $context = new RuleContext(data: ['draft' => true]);
        $presentNull = FieldValue::present($path, null);

        self::assertTrue((new Nullable($spy))->validate($presentNull, $context));
        self::assertTrue((new Sometimes($spy))->validate(FieldValue::missing($path), $context));
        self::assertTrue((new When(Conditions::not(Conditions::equals('draft', true)), $spy))->validate($presentNull, $context));
        self::assertSame(0, $spy->calls);

        $rule = new AllOf(new When(Conditions::not(Conditions::equals('draft', true)), $spy), $spy);
        $result = $rule->validate($presentNull, $context);
        self::assertInstanceOf(Violations::class, $result);
        self::assertCount(1, $result);
        self::assertSame('validation.invalid', $result->items[0]->messageId);
        self::assertSame($path, $result->items[0]->path);
        self::assertSame(1, $spy->calls);

        self::assertTrue((new OneOf($spy, new IsNull()))->validate($presentNull, new RuleContext(stopOnFirstFailure: true)));
        self::assertSame(2, $spy->calls);
        self::assertInstanceOf(Violations::class, (new Sequential($spy, $spy))->validate($presentNull, $context));
        self::assertSame(3, $spy->calls);
    }

    public function testWhenSelectsOneOrTwoBranchesAndRejectsNonBooleanResults(): void
    {
        $condition = static fn (FieldValue $field, RuleContext $context): bool => $context->resolve('active')->value === true;
        foreach ([new When($condition, new Required()), new When($condition, new Required(), new IsNull())] as $rule) {
            $validator = new Validator(['value' => $rule]);
            self::assertTrue($validator->validate(['active' => true, 'value' => 'ok']));
            self::assertInstanceOf(Violations::class, $validator->validate(['active' => true]));
            self::assertTrue($validator->validate(['active' => false, 'value' => null]));
        }

        $this->expectException(\UnexpectedValueException::class);
        (new When(static fn () => 1, new Required()))->validate(FieldValue::present(FieldPath::fromString('value'), 'ok'), new RuleContext());
    }

    public function testWhenCustomNameAndAlternativeBranchArePreserved(): void
    {
        $condition = static fn (FieldValue $field, RuleContext $context): bool => $context->resolve('enabled')->value === true;
        $rule = new When($condition, new Required(), new IsNull(), name: 'conditional_value');
        self::assertSame('conditional_value', $rule->name);
        $validator = new Validator(['value' => $rule]);
        self::assertTrue($validator->validate(['enabled' => false, 'value' => null]));
        self::assertInstanceOf(Violations::class, $validator->validate(['enabled' => false, 'value' => 'not null']));
        self::assertTrue($validator->validate(['enabled' => true, 'value' => 'present']));
        $this->expectException(\InvalidArgumentException::class);
        new When($condition, new Required(), name: '');
    }

    #[DataProvider('incompleteModifiers')]
    public function testIncompleteModifiersCannotSilentlyBypassValidation(string $definition): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function incompleteModifiers(): iterable
    {
        yield ['nullable'];
        yield ['sometimes'];
        yield ['required|nullable'];
        yield ['exclude_if("draft",true)'];
    }

    public function testNamedFactoryAndAttributeDoNotReparseArguments(): void
    {
        $factory = new RuleFactory();
        $factory = $factory->withFactory('capture', static function (array $args): RuleInterface {
            self::assertSame(['a,b|c', null, false, 0], $args);
            return new Required();
        });
        $attribute = new class extends \Componenta\Validation\Attribute\RuleAttribute {
            public function __construct() { parent::__construct('capture'); }
            protected function getParams(): array { return ['a,b|c', null, false, 0]; }
        };
        $rule = $attribute->buildRule($factory);
        self::assertInstanceOf(Required::class, $rule);
    }

    public function testArrayOfStopsBeforeEvaluatingAnotherItemOnlyInStopFirstMode(): void
    {
        $child = new class implements RuleInterface {
            public string $name { get => 'recorded'; }
            public array $paths = [];

            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                $this->paths[] = $field->path->value;
                if ($field->value === 'ok') {
                    return true;
                }
                return new Violations(new \Componenta\Validation\Error\Violation($field->path, 'custom.rejected'));
            }
        };
        $validator = new Validator(['items' => new \Componenta\Validation\Rule\ArrayOf($child)]);
        $data = ['items' => ['ok' => 'ok', 'a.b' => 'bad', '*' => 'bad']];
        $result = $validator->validate($data);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['items.ok', 'items.a\\.b', 'items.\\*'], $child->paths);
        self::assertSame([
            ['items.a\\.b', ['items', 'a.b'], 'custom.rejected', []],
            ['items.\\*', ['items', '*'], 'custom.rejected', []],
        ], RuleHarness::metadata($result));

        $child->paths = [];
        $result = $validator->validate($data, new \Componenta\Validation\ValidationOptions(stopOnFirstFailure: true));
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['items.ok', 'items.a\\.b'], $child->paths);
        self::assertSame([
            ['items.a\\.b', ['items', 'a.b'], 'custom.rejected', []],
        ], RuleHarness::metadata($result));
    }

    public function testOneOfRetainsTheFirstFailedBranchOnlyWhenAllAlternativesFailInStopFirstMode(): void
    {
        $path = FieldPath::fromString('value');
        $field = FieldValue::present($path, 'invalid');
        $first = new Violations(
            new \Componenta\Validation\Error\Violation($path, 'custom.first.a'),
            new \Componenta\Validation\Error\Violation($path, 'custom.first.b'),
        );
        $second = new Violations(new \Componenta\Validation\Error\Violation($path, 'custom.second'));
        $calls = [];
        $rule = new OneOf(
            new \Componenta\Validation\Rule\Callback(static function () use (&$calls, $first): Violations {
                $calls[] = 'first';
                return $first;
            }),
            new \Componenta\Validation\Rule\Callback(static function () use (&$calls, $second): Violations {
                $calls[] = 'second';
                return $second;
            }),
        );

        $result = $rule->validate($field, new RuleContext(stopOnFirstFailure: true));
        self::assertSame(['first', 'second'], $calls);
        self::assertSame($first, $result);

        $calls = [];
        $result = $rule->validate($field, new RuleContext());
        self::assertSame(['first', 'second'], $calls);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([...$first->items, ...$second->items], $result->items);
    }
}
