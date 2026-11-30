<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\ExcludeIf;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequiredCompositionContractTest extends TestCase
{
    public function testValueConditionsHaveEquivalentCompositionSuccessSemantics(): void
    {
        $states = [[], ['state' => null], ['state' => false], ['state' => 0], ['state' => '0'], ['state' => 'ready']];
        $path = FieldPath::fromString('value');
        $values = [
            [FieldValue::missing($path), false],
            [FieldValue::present($path, null), false],
            [FieldValue::present($path, ''), false],
            [FieldValue::present($path, " \t"), false],
            [FieldValue::present($path, []), false],
            [FieldValue::present($path, 0), true],
            [FieldValue::present($path, false), true],
            [FieldValue::present($path, '0'), true],
            [FieldValue::present($path, 'filled'), true],
            [FieldValue::present($path, [null]), true],
        ];

        foreach ([null, false, 0, 'ready'] as $expected) {
            $cases = [
                [(new RuleFactory())->createNamed('required_if', ['state', $expected]), When::forField('state', $expected, new Required()), true, true],
                [(new RuleFactory())->createNamed('required_unless', ['state', $expected]), new ExcludeIf('state', $expected, new Required()), false, true],
                [(new RuleFactory())->createNamed('prohibited_if', ['state', $expected]), When::forField('state', $expected, new Prohibited()), true, false],
                [(new RuleFactory())->createNamed('prohibited_unless', ['state', $expected]), new ExcludeIf('state', $expected, new Prohibited()), false, false],
            ];
            foreach ($states as $data) {
                $context = new RuleContext($data);
                $equal = array_key_exists('state', $data) && $data['state'] === $expected;
                foreach ($values as [$field, $filled]) {
                    foreach ($cases as [$specialized, $composition, $whenEqual, $mustBeFilled]) {
                        $trigger = $equal === $whenEqual;
                        $success = !$trigger || $filled === $mustBeFilled;
                        self::assertSame($success, $specialized->validate($field, $context) === true);
                        self::assertSame($success, $composition->validate($field, $context) === true);
                    }
                }
            }
        }
    }

    public function testRelatedPresenceConditionsHaveEquivalentCompositionSuccessSemantics(): void
    {
        $references = ['items.*.a', 'items.*.b'];
        $path = FieldPath::fromString('items.0.value');
        $states = [
            [[], false],
            [['v' => null], false],
            [['v' => ' '], false],
            [['v' => []], false],
            [['v' => false], true],
            [['v' => 0], true],
            [['v' => '0'], true],
            [['v' => [null]], true],
        ];
        $conditions = [
            [(new RuleFactory())->createNamed('required_with', $references), Conditions::anyFilled(...$references), static fn (int $n): bool => $n > 0],
            [(new RuleFactory())->createNamed('required_with_all', $references), Conditions::allFilled(...$references), static fn (int $n): bool => $n === 2],
            [(new RuleFactory())->createNamed('required_without', $references), Conditions::not(Conditions::allFilled(...$references)), static fn (int $n): bool => $n < 2],
            [(new RuleFactory())->createNamed('required_without_all', $references), Conditions::not(Conditions::anyFilled(...$references)), static fn (int $n): bool => $n === 0],
        ];

        foreach ($states as [$left, $leftFilled]) {
            foreach ($states as [$right, $rightFilled]) {
                $row = [];
                if (array_key_exists('v', $left)) {
                    $row['a'] = $left['v'];
                }
                if (array_key_exists('v', $right)) {
                    $row['b'] = $right['v'];
                }
                // Another item must never contribute to the current condition.
                $context = new RuleContext(['items' => [$row, ['a' => 1, 'b' => 1]]]);
                foreach ($states as [$value, $filled]) {
                    $field = array_key_exists('v', $value)
                        ? FieldValue::present($path, $value['v'])
                        : FieldValue::missing($path);
                    foreach ($conditions as [$specialized, $condition, $oracle]) {
                        $composition = new When($condition, new Required());
                        $success = !$oracle((int) $leftFilled + (int) $rightFilled) || $filled;
                        self::assertSame($success, $specialized->validate($field, $context) === true);
                        self::assertSame($success, $composition->validate($field, $context) === true);
                    }
                }
            }
        }
    }

    #[DataProvider('failureMetadata')]
    public function testSpecializedRulesPreserveTheirFailureMetadata(
        \Componenta\Validation\Rule\RuleInterface $rule,
        array $data,
        string $messageId,
        array $parameters,
    ): void {
        $path = FieldPath::fromString('value');
        $result = $rule->validate(FieldValue::missing($path), new RuleContext($data));
        self::assertInstanceOf(When::class, $rule);
        self::assertSame(substr($messageId, strlen('validation.')), $rule->name);
        self::assertInstanceOf(RuleFailure::class, $result);
        self::assertCount(1, $result->violations);
        self::assertSame($path, $result->violations[0]->path);
        self::assertSame($messageId, $result->violations[0]->messageId);
        self::assertSame($parameters, $result->violations[0]->parameters);
    }

    public static function failureMetadata(): iterable
    {
        $fields = ['a', 'b', 'c'];
        yield [(new RuleFactory())->createNamed('required_if', ['a', 0]), ['a' => 0], 'validation.required_if', ['field' => 'a', 'value' => 0]];
        yield [(new RuleFactory())->createNamed('required_unless', ['a', 0]), ['a' => '0'], 'validation.required_unless', ['field' => 'a']];
        yield [(new RuleFactory())->createNamed('required_with', $fields), ['a' => false, 'b' => '', 'c' => 0], 'validation.required_with', ['fields' => 'a, c']];
        yield [(new RuleFactory())->createNamed('required_with_all', $fields), ['a' => false, 'b' => 0, 'c' => 'yes'], 'validation.required_with_all', ['fields' => 'a, b, c']];
        yield [(new RuleFactory())->createNamed('required_without', $fields), ['a' => false, 'b' => null], 'validation.required_without', ['fields' => 'b, c']];
        yield [(new RuleFactory())->createNamed('required_without_all', $fields), ['a' => null, 'b' => []], 'validation.required_without_all', ['fields' => 'a, b, c']];
    }

    #[DataProvider('conditionDisplayValues')]
    public function testConditionalFailuresPreserveTypedParametersAndFormatThem(mixed $expected, string $display): void
    {
        $path = FieldPath::fromString('value');
        $formatter = \Componenta\Validation\Formatter\MessageFormatter::fromDefaults();
        $factory = new RuleFactory();
        foreach ([
            ['required_if', FieldValue::missing($path), 'This field is required because a equals '],
            ['prohibited_if', FieldValue::present($path, 'filled'), 'This field is prohibited when a is '],
        ] as [$name, $field, $prefix]) {
            $rule = $factory->createNamed($name, ['a', $expected]);
            $result = $rule->validate($field, new RuleContext(['a' => $expected]));
            self::assertInstanceOf(RuleFailure::class, $result);
            self::assertCount(1, $result->violations);
            $violation = $result->violations[0];
            self::assertSame(['field' => 'a', 'value' => $expected], $violation->parameters);
            self::assertSame($prefix . $display . '.', $formatter->format($violation, 'en_US'));
        }
    }

    public static function conditionDisplayValues(): iterable
    {
        yield 'false' => [false, 'false'];
        yield 'true' => [true, 'true'];
        yield 'null' => [null, 'NULL'];
        yield 'zero' => [0, '0'];
        yield 'string zero' => ['0', '0'];
        yield 'decimal' => [1.5, '1.5'];
    }

    #[DataProvider('relatedRules')]
    public function testRelatedFieldsRejectDuplicateBoundReferencesEvenWhenAConditionIsAlreadyDecided(string $name): void
    {
        $rule = (new RuleFactory())->createNamed($name, ['items.*.active', 'items.0.active']);
        $field = FieldValue::present(FieldPath::fromString('items.0.value'), 'filled');
        $context = new RuleContext(['items' => [['active' => true]]]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Related fields must resolve to distinct other fields.');
        $rule->validate($field, $context);
    }

    #[DataProvider('relatedRules')]
    public function testRelatedFieldsRejectInvalidReferencesAtConstruction(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createNamed($name, ['a', 'items.*suffix.value']);
    }

    public static function relatedRules(): iterable
    {
        yield ['required_with'];
        yield ['required_with_all'];
        yield ['required_without'];
        yield ['required_without_all'];
    }
}
