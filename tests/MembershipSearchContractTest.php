<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\NotIn;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use Componenta\Validation\WorkType;
use PHPUnit\Framework\TestCase;

final class MembershipSearchContractTest extends TestCase
{
    public function testStrictSearchAgreesWithNativeIdentityForSmallAndIndexedLists(): void
    {
        $resource = fopen('php://memory', 'r+');
        $closed = fopen('php://memory', 'r+');
        self::assertIsResource($resource);
        self::assertIsResource($closed);
        fclose($closed);
        $object = new \stdClass();
        $shared = [NAN];
        $values = [
            null, false, true, '', '0', '1', '01', 'i:1', 's:1', 'b:0', 'null',
            0, 1, -1, PHP_INT_MIN, PHP_INT_MAX, 0.0, -0.0, 1.0, 2.5,
            INF, -INF, NAN, [], [1], ['1'], [NAN], $shared,
            ['a' => 1, 'b' => 2], ['b' => 2, 'a' => 1],
            $object, clone $object, $resource, $closed,
            'r:' . (int) $resource, 'o:' . spl_object_id($object), "a\0b",
        ];
        try {
            // Different subsets force positive and negative outcomes for
            // every type; both native and indexed paths must agree.
            $large = array_map(static fn (int $i): string => 'padding-' . $i, range(1, 40));
            $context = new RuleContext(limits: new ValidationLimits(maxPairwiseComparisons: null));
            $path = FieldPath::fromString('value');
            foreach ([[], $large] as $padding) {
                foreach ($values as $candidate) {
                    $list = [...$padding, $candidate];
                    $in = new In($list);
                    $notIn = new NotIn($list);
                    foreach ($values as $value) {
                        $expected = in_array($value, $list, true);
                        self::assertSame($expected, $in($value));
                        self::assertSame(!$expected, $notIn($value));
                        $field = FieldValue::present($path, $value);
                        self::assertSame($expected, $in->validate($field, $context) === true);
                        self::assertSame(!$expected, $notIn->validate($field, $context) === true);
                    }
                }
            }
            $list = [...$large, $resource];
            $in = new In($list);
            $notIn = new NotIn($list);
            self::assertTrue($in($resource));
            self::assertFalse($notIn($resource));
            fclose($resource);
            self::assertTrue($in($resource));
            self::assertFalse($notIn($resource));
            self::assertFalse($in($closed));
            self::assertTrue($notIn($closed));
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }

    public function testLooseMembershipPreservesNativeNonTransitiveComparison(): void
    {
        $values = [null, false, true, 0, 1, -1, 1.0, -0.0, INF, NAN, '', '0', '01', '1e0', '1.0', 'text', [], [1], ['1']];
        foreach ($values as $candidate) {
            $in = new In([$candidate], strict: false);
            $notIn = new NotIn([$candidate], strict: false);
            foreach ($values as $value) {
                $expected = in_array($value, [$candidate], false);
                self::assertSame($expected, $in($value));
                self::assertSame(!$expected, $notIn($value));
            }
        }
    }

    public function testLooseMembershipChargesOnlyExecutedComparisonsAndStopsBeforeUserCode(): void
    {
        $calls = [];
        $makeCandidate = static function (string $name) use (&$calls): object {
            return new class($name, $calls) implements \Stringable {
                public function __construct(private string $name, private array &$calls) {}
                public function __toString(): string
                {
                    $this->calls[] = $this->name;
                    return $this->name;
                }
            };
        };
        $first = $makeCandidate('first');
        $second = $makeCandidate('second');
        $context = new RuleContext(limits: new ValidationLimits(maxPairwiseComparisons: 2));
        $path = FieldPath::fromString('value');
        $in = new In([$first, $second], strict: false);
        $notIn = new NotIn([$first, $second], strict: false);
        self::assertTrue($in->validate(FieldValue::present($path, 'first'), $context));
        self::assertSame(['first'], $calls);
        self::assertSame(1, $context->budget->remaining(WorkType::PairwiseComparison));

        try {
            $notIn->validate(FieldValue::present($path, 'second'), $context);
            self::fail('The second comparison exceeded the shared budget.');
        } catch (ValidationLimitExceeded $exception) {
            self::assertSame('maxPairwiseComparisons', $exception->limit);
        }
        self::assertSame(['first', 'first'], $calls);
        self::assertSame(0, $context->budget->remaining(WorkType::PairwiseComparison));

        // Missing observations always reject, without any comparison.
        foreach ([$in, $notIn] as $rule) {
            self::assertInstanceOf(Violations::class, $rule->validate(FieldValue::missing($path), $context));
        }
        self::assertSame(['first', 'first'], $calls);
    }

    public function testStrictArraySearchChargesOnlyArrayComparisonsAndSharesTheRunBudget(): void
    {
        $values = [...range(1, 40), [1], [2]];
        $context = new RuleContext(limits: new ValidationLimits(maxPairwiseComparisons: 2));
        $path = FieldPath::fromString('value');
        $in = new In($values);
        $notIn = new NotIn($values);
        self::assertTrue($in->validate(FieldValue::present($path, 40), $context));
        self::assertSame(2, $context->budget->remaining(WorkType::PairwiseComparison));
        self::assertInstanceOf(Violations::class, $notIn->validate(FieldValue::present($path, [1]), $context));
        self::assertSame(1, $context->budget->remaining(WorkType::PairwiseComparison));

        $validator = new Validator(['value' => new OneOf($in, new Required())],
            limits: new ValidationLimits(maxPairwiseComparisons: 1));
        try {
            $validator->validate(['value' => [2]]);
            self::fail('An unevaluated alternative was accepted after budget exhaustion.');
        } catch (ValidationLimitExceeded $exception) {
            self::assertSame('maxPairwiseComparisons', $exception->limit);
        }
        self::assertTrue($validator->withLimits(new ValidationLimits(maxPairwiseComparisons: 2))->validate(['value' => [2]]));
        self::assertTrue($notIn->validate(FieldValue::present($path, [3]), new RuleContext(
            limits: new ValidationLimits(maxPairwiseComparisons: 2),
        )));
        self::assertTrue((new NotIn(range(1, 40)))->validate(FieldValue::present($path, [1]), new RuleContext(
            limits: new ValidationLimits(maxPairwiseComparisons: 0),
        )));
    }

    public function testStrictIndexIsRebuiltAfterSerializationWithoutPersistingDerivedState(): void
    {
        $values = [...range(1, 50), '1', null, false, 1.0, [1]];
        foreach ([In::class, NotIn::class] as $class) {
            $rule = new $class($values);
            $cold = serialize($rule);
            foreach ([1, '1', 1.0, [1], [2], false, null, 'missing'] as $value) {
                $expected = in_array($value, $values, true);
                self::assertSame($class === In::class ? $expected : !$expected, $rule($value));
            }
            self::assertSame($cold, serialize($rule));
            $copy = unserialize($cold);
            self::assertInstanceOf($class, $copy);
            foreach ([1, '1', 1.0, [1], [2], false, null, 'missing'] as $value) {
                self::assertSame($rule($value), $copy($value));
            }
        }
    }
}
