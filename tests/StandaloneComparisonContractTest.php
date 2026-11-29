<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Confirmed;
use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\Equals;
use Componenta\Validation\Rule\NotEquals;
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
        self::assertInstanceOf(\Componenta\Validation\Rule\RuleFailure::class, (new Confirmed('other'))->validate($field, $context));
    }
}
