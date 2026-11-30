<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Confirmed;
use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\Equals;
use Componenta\Validation\Rule\NotEquals;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\NotIn;
use Componenta\Validation\Conditions;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class StandaloneComparisonContractTest extends TestCase
{
    #[DataProvider('binaryRules')]
    #[RunInSeparateProcess]
    public function testCyclicOperandsFailWithoutFatalNativeComparison(RuleInterface $rule, bool $leftIsCyclic): void
    {
        $left = [];
        $left['self'] = &$left;
        $right = [];
        $right['self'] = &$right;

        // Both positions must be checked, including a cyclic operand against
        // an otherwise non-recursive value.
        $a = $leftIsCyclic ? $left : ['self' => []];
        $b = $leftIsCyclic ? $right : $left;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation input cannot contain recursive collections.');
        $rule($a, $b);
    }

    public static function binaryRules(): iterable
    {
        foreach ([
            new Equals('other'),
            new Equals('other', strict: false),
            new NotEquals('other'),
            new NotEquals('other', strict: false),
            new Confirmed('other'),
        ] as $index => $rule) {
            yield $index . ' left' => [$rule, true];
            yield $index . ' right' => [$rule, false];
        }
    }

    #[DataProvider('distinctModes')]
    #[RunInSeparateProcess]
    public function testDistinctRejectsCyclicItemsInsteadOfTerminatingTheProcess(bool $strict): void
    {
        $left = [];
        $left['self'] = &$left;
        $right = [];
        $right['self'] = &$right;
        $this->expectException(InvalidArgumentException::class);
        (new Distinct(strict: $strict))([$left, $right]);
    }

    public static function distinctModes(): iterable
    {
        yield 'strict' => [true];
        yield 'loose' => [false];
    }

    #[DataProvider('membershipRules')]
    #[RunInSeparateProcess]
    public function testMembershipRejectsCyclicOperandsBeforeNativeComparison(RuleInterface $rule): void
    {
        $cyclic = [];
        $cyclic[0] = &$cyclic;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation input cannot contain recursive collections.');
        $rule($cyclic);
    }

    public static function membershipRules(): iterable
    {
        foreach ([true, false] as $strict) {
            yield [new In([[[]]], $strict)];
            yield [new NotIn([[[]]], $strict)];
        }
    }

    public function testMembershipPreservesNativeStrictAndLooseEqualityForAcyclicOperands(): void
    {
        $allowed = [[1]];
        $path = FieldPath::fromString('value');
        $context = new RuleContext();
        foreach ([true, false] as $strict) {
            $in = new In($allowed, $strict);
            $notIn = new NotIn($allowed, $strict);
            foreach ([[1], ['1'], [2], [], null] as $value) {
                $expected = in_array($value, $allowed, $strict);
                $field = FieldValue::present($path, $value);
                self::assertSame($expected, $in($value));
                self::assertSame(!$expected, $notIn($value));
                self::assertSame($expected, $in->validate($field, $context) === true);
                self::assertSame(!$expected, $notIn->validate($field, $context) === true);
            }
        }
    }

    #[DataProvider('conditionalRules')]
    #[RunInSeparateProcess]
    public function testConditionalPredicatesRejectCyclicComparisonOperands(string $class): void
    {
        $cyclic = [];
        $cyclic[0] = &$cyclic;
        $rule = new When(Conditions::equals('other', [[]]), new $class());
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation input cannot contain recursive collections.');
        $rule->validate(FieldValue::present(FieldPath::fromString('value'), ''), new RuleContext(['other' => $cyclic]));
    }

    public static function conditionalRules(): iterable
    {
        yield [Required::class];
        yield [Prohibited::class];
    }

    public function testConditionalPredicatesPreserveStrictComparison(): void
    {
        $required = new When(Conditions::equals('other', [1]), new Required());
        $prohibited = new When(Conditions::equals('other', [1]), new Prohibited());
        $path = FieldPath::fromString('value');
        foreach ([[[1], false], [['1'], true], [[], true]] as [$other, $success]) {
            $context = new RuleContext(['other' => $other]);
            self::assertSame($success, $required->validate(FieldValue::present($path, ''), $context) === true);
            self::assertSame($success, $prohibited->validate(FieldValue::present($path, 'x'), $context) === true);
        }
    }

    public function testSharedAcyclicArraysAndNativeStrictIdentityRemainValidInputs(): void
    {
        $item = ['key' => 1];
        $left = [&$item, &$item];
        $right = [['key' => 1], ['key' => 1]];
        self::assertTrue((new Equals('other'))($left, $right));
        self::assertTrue((new Confirmed('other'))($left, $right));
        self::assertFalse((new NotEquals('other'))($left, $right));
        self::assertFalse((new Distinct())($left));

        $shared = [NAN];
        self::assertTrue((new Equals('other'))($shared, $shared));
        self::assertFalse((new Distinct())([$shared, $shared]));
        self::assertTrue((new Distinct())([[NAN], [NAN]]));
    }

    public function testContextualComparisonsRetainStrictAndLooseValueSemantics(): void
    {
        $field = FieldValue::present(FieldPath::fromString('value'), ['value' => 1]);
        $context = new RuleContext(['other' => ['value' => '1']]);
        self::assertTrue((new Equals('other', strict: false))->validate($field, $context));
        self::assertTrue((new NotEquals('other'))->validate($field, $context));
        self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, (new Confirmed('other'))->validate($field, $context));
    }

    #[DataProvider('objectComparisons')]
    #[RunInSeparateProcess]
    public function testLooseObjectComparisonPropagatesNativeRecursionErrors(string $name, bool $contextual): void
    {
        $left = new \stdClass();
        $left->self = $left;
        $right = new \stdClass();
        $right->self = $right;

        // Native object comparison, unlike strict identity, may descend into
        // borrowed object state. Establish the engine's behavior independently.
        try {
            $left == $right;
            self::fail('Native comparison unexpectedly accepted a recursive dependency.');
        } catch (\Error $native) {
            $this->expectException($native::class);
            $this->expectExceptionMessage($native->getMessage());
        }

        $rule = match ($name) {
            'equals' => new Equals('other', strict: false),
            'not_equals' => new NotEquals('other', strict: false),
            'in' => new In([$right], strict: false),
            'not_in' => new NotIn([$right], strict: false),
            'distinct' => new Distinct(strict: false),
        };
        $value = $name === 'distinct' ? [$left, $right] : $left;
        if ($contextual) {
            (new \Componenta\Validation\Validator(['value' => $rule]))->validate(['value' => $value, 'other' => $right]);
        } elseif ($name === 'equals' || $name === 'not_equals') {
            $rule($value, $right);
        } else {
            $rule($value);
        }
    }

    public static function objectComparisons(): iterable
    {
        foreach (['equals', 'not_equals', 'in', 'not_in', 'distinct'] as $name) {
            yield $name . ' standalone' => [$name, false];
            yield $name . ' contextual' => [$name, true];
        }
    }

    public function testStrictComparisonKeepsRecursiveBorrowedObjectIdentity(): void
    {
        $left = new \stdClass();
        $left->self = $left;
        $right = new \stdClass();
        $right->self = $right;
        $path = FieldPath::fromString('value');
        $context = new RuleContext(['other' => $left]);

        foreach ([
            [new Equals('other'), $left, true],
            [new Equals('other'), $right, false],
            [new NotEquals('other'), $right, true],
            [new Confirmed('other'), $left, true],
            [new In([$left]), $right, false],
            [new NotIn([$left]), $right, true],
            [new Distinct(), [$left, $right], true],
            [new Distinct(), [$left, $left], false],
        ] as [$rule, $value, $expected]) {
            $standalone = match (true) {
                $rule instanceof Equals, $rule instanceof NotEquals, $rule instanceof Confirmed => $rule($value, $left),
                default => $rule($value),
            };
            self::assertSame($expected, $standalone);
            self::assertSame($expected, $rule->validate(FieldValue::present($path, $value), $context) === true);
        }
    }
}
