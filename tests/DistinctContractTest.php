<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use Componenta\Validation\Rule\RuleFactory;
use PHPUnit\Framework\TestCase;

final class DistinctContractTest extends TestCase
{
    public function testStrictIdentityIsNotCoercingEquality(): void
    {
        $rule = new Distinct();
        self::assertTrue($rule([1, '1', 1.0, true, null, '', false, 0, NAN, NAN, INF, -INF]));
        self::assertFalse($rule([0.0, -0.0]));
        self::assertFalse($rule([INF, INF]));
        self::assertFalse($rule(['x', 'x']));
        self::assertTrue($rule([[1], ['1']]));
        self::assertFalse($rule([[1], [1]]));
        $object = new class {
            public function __serialize(): array { throw new \LogicException('Must not serialize.'); }
        };
        self::assertTrue($rule([$object, clone $object]));
        self::assertFalse($rule([$object, $object]));
        self::assertFalse((new Distinct(strict: false))([1, '1']));
    }

    public function testSelectedKeyMustExistInEveryItem(): void
    {
        $rule = new Distinct('profile.id');
        self::assertTrue($rule([['profile' => ['id' => null]], ['profile' => ['id' => 1]]]));
        self::assertFalse($rule([['profile' => ['id' => 1]], ['profile' => []]]));
        self::assertFalse($rule([['profile' => ['id' => 1]], ['profile' => ['id' => 1]]]));
        self::assertFalse($rule([null]));
        self::assertTrue((new Distinct('a\.b'))([['a.b' => 1], ['a.b' => 2]]));
    }

    public function testCaseFoldingAndFactoryOptions(): void
    {
        $rule = (new RuleFactory())->createRule('distinct(null,true,true)');
        self::assertFalse($rule(['Straße', 'STRASSE']));
        self::assertFalse($rule(["\xff"]));
        self::assertTrue($rule(['É', 'b']));
        self::assertTrue((new Distinct())(['Straße', 'STRASSE']));
    }

    public function testLargeScalarArray(): void
    {
        $rule = new Distinct();
        $values = range(0, 9999);
        self::assertTrue($rule($values));
        $values[] = 1234;
        self::assertFalse($rule($values));
    }

    public function testPairwiseBudgetIsInclusiveAndSharedAcrossCompositeRules(): void
    {
        $rule = new Distinct(strict: false);
        $validator = new Validator(['items' => new AllOf($rule, $rule)]);
        $input = ['items' => [1, 2, 3]]; // three comparisons in each evaluation
        self::assertTrue($validator->withLimits(new ValidationLimits(maxPairwiseComparisons: 6))->validate($input));
        try {
            $validator->withLimits(new ValidationLimits(maxPairwiseComparisons: 5))->validate($input);
            self::fail('Pairwise comparison budget was not enforced.');
        } catch (ValidationLimitExceeded $e) {
            self::assertSame('maxPairwiseComparisons', $e->limit);
        }

        $single = new Validator(['items' => $rule], limits: new ValidationLimits(maxPairwiseComparisons: 1));
        self::assertInstanceOf(Violations::class, $single->validate(['items' => [1, '1', 3]]));
        self::assertTrue($single->validate(['items' => [1, 2]]));
        self::assertTrue($single->withLimits(new ValidationLimits(maxPairwiseComparisons: null))->validate($input));
    }

    public function testStrictScalarFastPathDoesNotConsumePairwiseBudget(): void
    {
        $validator = new Validator(['items' => new Distinct()], limits: new ValidationLimits(maxPairwiseComparisons: 0));
        self::assertTrue($validator->validate(['items' => range(0, 1000)]));
        self::assertInstanceOf(Violations::class, $validator->validate(['items' => [1, 1]]));
        $this->expectException(ValidationLimitExceeded::class);
        $validator->validate(['items' => [[1], [2]]]);
    }

    public function testSelectedArrayIdentityMatchesDirectComparison(): void
    {
        $shared = [NAN];
        $rule = new Distinct('item.key');
        self::assertFalse($rule([['item' => ['key' => $shared]], ['item' => ['key' => $shared]]]));
        self::assertTrue($rule([['item' => ['key' => [NAN]]], ['item' => ['key' => [NAN]]]]));
        self::assertFalse($rule([['item' => ['key' => null]], ['item' => ['key' => null]]]));
        self::assertTrue($rule([['item' => ['key' => null]], ['item' => ['key' => '']]]));
    }

    public function testStrictPairwiseComparisonAgreesWithNativePhpEquality(): void
    {
        $first = fopen('php://memory', 'r+');
        $second = fopen('php://memory', 'r+');
        $closedFirst = fopen('php://memory', 'r+');
        $closedSecond = fopen('php://memory', 'r+');
        fclose($closedFirst);
        fclose($closedSecond);
        $object = new \stdClass();
        try {
            $values = [
                null, false, true, '', '0', '1', 'i:1', 's:1', 'b:1', 'null',
                0, 1, -1, PHP_INT_MIN, PHP_INT_MAX,
                0.0, -0.0, 1.0, 1.5, 2.5, INF, -INF, NAN,
                "a\0b", "a\0c", [], [1], ['1'], ['a' => 1, 'b' => 2],
                ['b' => 2, 'a' => 1], $object, clone $object,
                $first, $second, $closedFirst, $closedSecond,
                'r:' . (int) $first, 'o:' . spl_object_id($object),
            ];
            $rule = new Distinct();
            $selected = new Distinct('id');
            foreach ($values as $i => $left) {
                foreach ($values as $j => $right) {
                    $expected = $left !== $right;
                    self::assertSame($expected, $rule([$left, $right]), "direct pair $i/$j");
                    self::assertSame($expected, $selected([['id' => $left], ['id' => $right]]), "selected pair $i/$j");
                }
            }
        } finally {
            fclose($first);
            fclose($second);
        }
    }

    public function testLooseScalarAndArrayComparisonRetainsNativeNonTransitiveEquality(): void
    {
        $values = [null, false, true, 0, 1, -1, 1.0, 2.5, INF, NAN, '', '0', '01', '1e0', '1.0', 'text', [], [1], ['1']];
        $rule = new Distinct(strict: false);
        foreach ($values as $i => $left) {
            foreach ($values as $j => $right) {
                self::assertSame($left != $right, $rule([$left, $right]), "loose pair $i/$j");
            }
        }
        // Comparing only adjacent values or keeping one representative of
        // each loose-equality group is not equivalent to all-pairs equality.
        self::assertFalse($rule([0, 'text', false]));
        self::assertTrue($rule([0, 'text']));
    }

    public function testConcreteKeySelectionsHaveTheSameMeaningInAllConstructionModes(): void
    {
        $factory = new RuleFactory();
        foreach ([
            ['', '', false],
            ['a\\.b', 'a.b', false],
            ['\\*', '*', false],
            ['0', 0, true],
        ] as [$path, $key, $strict]) {
            $rules = [
                new Distinct($path, $strict),
                $factory->createNamed('distinct', [$path, $strict]),
                $factory->createRule('distinct(' . json_encode($path, JSON_THROW_ON_ERROR) . ',' . ($strict ? 'true' : 'false') . ')'),
            ];

            foreach ($rules as $rule) {
                $validator = new Validator(['items' => $rule]);
                foreach ([
                    [ [[$key => 1], [$key => 2]], true, null ],
                    [ [[$key => 1], [$key => 1]], false, Distinct::DUPLICATES_MESSAGE_ID ],
                    [ [[$key => 1], []], false, Distinct::MISSING_KEY_MESSAGE_ID ],
                    [ [[$key => null], [$key => null]], false, Distinct::DUPLICATES_MESSAGE_ID ],
                    [ [[$key => 1], [$key => '1']], $strict, $strict ? null : Distinct::DUPLICATES_MESSAGE_ID ],
                ] as [$items, $expected, $message]) {
                    self::assertSame($expected, $rule($items));
                    $result = $validator->validate(['items' => $items]);
                    if ($expected) {
                        self::assertTrue($result);
                    } else {
                        self::assertInstanceOf(Violations::class, $result);
                        self::assertCount(1, $result);
                        self::assertSame($message, $result->items[0]->messageId);
                        self::assertSame('items', $result->items[0]->path->value);
                    }
                }
            }
        }
    }

    public function testWildcardIsNotAConcreteDistinctKey(): void
    {
        $factory = new RuleFactory();
        foreach ([
            static fn () => new Distinct('*'),
            static fn () => $factory->createNamed('distinct', ['*']),
            static fn () => $factory->createRule('distinct("*")'),
        ] as $construct) {
            try {
                $construct();
                self::fail('Unescaped wildcard accepted as a concrete key.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('wildcard', $exception->getMessage());
            }
        }
    }
}
