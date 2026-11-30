<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Error\Violations;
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
                [(new RuleFactory())->createNamed('required_unless', ['state', $expected]), new When(Conditions::not(Conditions::equals('state', $expected)), new Required()), false, true],
                [(new RuleFactory())->createNamed('prohibited_if', ['state', $expected]), When::forField('state', $expected, new Prohibited()), true, false],
                [(new RuleFactory())->createNamed('prohibited_unless', ['state', $expected]), new When(Conditions::not(Conditions::equals('state', $expected)), new Prohibited()), false, false],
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
    public function testConditionalDeclarationsUseOnlyCanonicalBranchDiagnostics(
        string $name,
        array $arguments,
        array $data,
        bool $prohibited,
    ): void {
        $path = FieldPath::fromString('value');
        $field = $prohibited ? FieldValue::present($path, 'filled') : FieldValue::missing($path);
        $rule = (new RuleFactory())->createNamed($name, $arguments);
        $result = $rule->validate($field, new RuleContext($data));
        self::assertInstanceOf(When::class, $rule);
        self::assertSame('when', $rule->name);
        self::assertInstanceOf(Violations::class, $result);
        self::assertCount(1, $result);
        self::assertSame($path, $result->items[0]->path);
        self::assertSame($prohibited ? Prohibited::MESSAGE_ID : Required::REQUIRED_MESSAGE_ID, $result->items[0]->messageId);
        self::assertSame([], $result->items[0]->parameters);
        $formatter = \Componenta\Validation\Formatter\MessageFormatter::fromDefaults();
        self::assertSame(
            $prohibited ? 'This field must be absent or empty.' : 'This field is required.',
            $formatter->format($result->items[0], 'en_US'),
        );
    }

    public static function failureMetadata(): iterable
    {
        $fields = ['a', 'b', 'c'];
        yield ['required_if', ['a', 0], ['a' => 0], false];
        yield ['required_unless', ['a', 0], ['a' => '0'], false];
        yield ['required_with', $fields, ['a' => false, 'b' => '', 'c' => 0], false];
        yield ['required_with_all', $fields, ['a' => false, 'b' => 0, 'c' => 'yes'], false];
        yield ['required_without', $fields, ['a' => false, 'b' => null], false];
        yield ['required_without_all', $fields, ['a' => null, 'b' => []], false];
        yield ['prohibited_if', ['a', false], ['a' => false], true];
        yield ['prohibited_unless', ['a', false], ['a' => 0], true];
    }

    public function testConditionalRejectionDoesNotRetainConfiguredSecret(): void
    {
        $secret = 'private-conditional-value';
        $rule = (new RuleFactory())->createNamed('required_if', ['a', $secret]);
        $result = $rule->validate(FieldValue::missing(FieldPath::fromString('value')), new RuleContext(['a' => $secret]));
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([], $result->items[0]->parameters);
        self::assertStringNotContainsString($secret, serialize($result));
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
