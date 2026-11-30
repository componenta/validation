<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\ExcludeIf;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\ProhibitedIf;
use Componenta\Validation\Rule\ProhibitedUnless;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RequiredIf;
use Componenta\Validation\Rule\RequiredUnless;
use Componenta\Validation\Rule\RequiredWith;
use Componenta\Validation\Rule\RequiredWithAll;
use Componenta\Validation\Rule\RequiredWithout;
use Componenta\Validation\Rule\RequiredWithoutAll;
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
                [new RequiredIf('state', $expected), When::forField('state', $expected, new Required()), true, true],
                [new RequiredUnless('state', $expected), new ExcludeIf('state', $expected, new Required()), false, true],
                [new ProhibitedIf('state', $expected), When::forField('state', $expected, new Prohibited()), true, false],
                [new ProhibitedUnless('state', $expected), new ExcludeIf('state', $expected, new Prohibited()), false, false],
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
        // These are conditions, not child rule failures. The same Required
        // predicate is used for the resolved field values.
        $countFilled = static function (FieldValue $field, RuleContext $context) use ($references): int {
            $required = new Required();
            $count = 0;
            foreach ($references as $reference) {
                $other = $context->resolve($reference, $field->path);
                $count += (int) ($other->present && $required($other->value));
            }
            return $count;
        };
        $conditions = [
            [new RequiredWith($references), static fn (int $n): bool => $n > 0],
            [new RequiredWithAll($references), static fn (int $n): bool => $n === 2],
            [new RequiredWithout($references), static fn (int $n): bool => $n < 2],
            [new RequiredWithoutAll($references), static fn (int $n): bool => $n === 0],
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
                    foreach ($conditions as [$specialized, $condition]) {
                        $composition = new When(
                            static fn (FieldValue $f, RuleContext $ctx): bool => $condition($countFilled($f, $ctx)),
                            new Required(),
                        );
                        $success = !$condition((int) $leftFilled + (int) $rightFilled) || $filled;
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
        self::assertInstanceOf(RuleFailure::class, $result);
        self::assertCount(1, $result->violations);
        self::assertSame($path, $result->violations[0]->path);
        self::assertSame($messageId, $result->violations[0]->messageId);
        self::assertSame($parameters, $result->violations[0]->parameters);
    }

    public static function failureMetadata(): iterable
    {
        $fields = ['a', 'b', 'c'];
        yield [new RequiredIf('a', 0), ['a' => 0], 'validation.required_if', ['field' => 'a', 'value' => '0']];
        yield [new RequiredUnless('a', 0), ['a' => '0'], 'validation.required_unless', ['field' => 'a']];
        yield [new RequiredWith($fields), ['a' => false, 'b' => '', 'c' => 0], 'validation.required_with', ['fields' => 'a, c']];
        yield [new RequiredWithAll($fields), ['a' => false, 'b' => 0, 'c' => 'yes'], 'validation.required_with_all', ['fields' => 'a, b, c']];
        yield [new RequiredWithout($fields), ['a' => false, 'b' => null], 'validation.required_without', ['fields' => 'b, c']];
        yield [new RequiredWithoutAll($fields), ['a' => null, 'b' => []], 'validation.required_without_all', ['fields' => 'a, b, c']];
    }

    #[DataProvider('relatedRules')]
    public function testRelatedFieldsRejectDuplicateBoundReferencesEvenWhenAConditionIsAlreadyDecided(string $class): void
    {
        $rule = new $class(['items.*.active', 'items.0.active']);
        $field = FieldValue::present(FieldPath::fromString('items.0.value'), 'filled');
        $context = new RuleContext(['items' => [['active' => true]]]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Related fields must resolve to distinct other fields.');
        $rule->validate($field, $context);
    }

    #[DataProvider('relatedRules')]
    public function testRelatedFieldsRejectInvalidReferencesAtConstruction(string $class): void
    {
        $this->expectException(InvalidArgumentException::class);
        new $class(['a', 'items.*suffix.value']);
    }

    public static function relatedRules(): iterable
    {
        yield [RequiredWith::class];
        yield [RequiredWithAll::class];
        yield [RequiredWithout::class];
        yield [RequiredWithoutAll::class];
    }
}
