<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\ArrayOf;
use Componenta\Validation\Rule\Exists;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\MultipleOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Sequential;
use Componenta\Validation\Rule\Unique;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ValidationResourceLimitsTest extends TestCase
{
    private function assertExceeded(string $limit, callable $operation): void
    {
        try {
            $operation();
            self::fail('Validation did not enforce ' . $limit);
        } catch (ValidationLimitExceeded $e) {
            self::assertSame($limit, $e->limit);
        }
    }

    public function testDefaultResourcePolicyMatchesTheDocumentedBudgets(): void
    {
        $limits = new ValidationLimits();
        self::assertSame(64, $limits->maxDepth);
        self::assertSame(100_000, $limits->maxInputNodes);
        self::assertSame(16 * 1024 * 1024, $limits->maxInputBytes);
        self::assertSame(100_000, $limits->maxTargets);
        self::assertSame(16 * 1024 * 1024, $limits->maxPathBytes);
        self::assertSame(100_000, $limits->maxRuleEvaluations);
        self::assertSame(10_000, $limits->maxViolations);
        self::assertSame(1_000, $limits->maxRecordLookups);
        self::assertSame(1_000_000, $limits->maxPairwiseComparisons);
        self::assertSame(16 * 1024 * 1024, $limits->maxDivisibilityWork);

        $budget = (new RuleContext())->budget;
        self::assertSame(1_000, $budget->remaining(\Componenta\Validation\WorkType::RecordLookup));
        self::assertSame(1_000_000, $budget->remaining(\Componenta\Validation\WorkType::PairwiseComparison));
        self::assertSame(16 * 1024 * 1024, $budget->remaining(\Componenta\Validation\WorkType::Divisibility));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('resourceLimits')]
    public function testEachLimitAllowsZeroAndNullButRejectsNegativeValues(string $name): void
    {
        $baseline = get_object_vars(new ValidationLimits());
        foreach ([0, null, PHP_INT_MAX] as $value) {
            $limits = new ValidationLimits(...[$name => $value]);
            self::assertSame($value, $limits->{$name});
            $expected = $baseline;
            $expected[$name] = $value;
            self::assertSame($expected, get_object_vars($limits));
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation limit ' . $name . ' must be nonnegative or null.');
        new ValidationLimits(...[$name => -1]);
    }

    public static function resourceLimits(): iterable
    {
        foreach ([
            'maxDepth', 'maxInputNodes', 'maxInputBytes', 'maxTargets', 'maxPathBytes',
            'maxRuleEvaluations', 'maxViolations', 'maxRecordLookups', 'maxPairwiseComparisons',
            'maxDivisibilityWork',
        ] as $limit) {
            yield $limit => [$limit];
        }
    }

    public function testMaterializationLimitCountsYieldsEvenWithRepeatedKeys(): void
    {
        $yields = 0;
        $data = (static function () use (&$yields): iterable {
            for ($i = 0; $i < 5; ++$i) {
                ++$yields;
                yield 'name' => 'ok';
            }
        })();
        $validator = new Validator(['name' => new Required()], limits: new ValidationLimits(maxInputNodes: 2));
        $this->assertExceeded('maxInputNodes', fn () => $validator->validate($data, new ValidationOptions(stopOnFirstFailure: true)));
        self::assertSame(3, $yields);
        self::assertTrue($validator->validate(['name' => 'ok', 'other' => 1]));
        self::assertTrue($validator->validate(['name' => 'ok']));
    }

    public function testYieldedArraysAreBoundedBeforeRequestingAnotherValue(): void
    {
        foreach ([
            [new ValidationLimits(maxInputNodes: 2), 'maxInputNodes'],
            [new ValidationLimits(maxInputBytes: 5), 'maxInputBytes'],
            [new ValidationLimits(maxDepth: 0), 'maxDepth'],
        ] as [$limits, $name]) {
            $data = (static function (): iterable {
                yield 'row' => ['a' => 'abc', 'b' => 'def'];
                throw new \LogicException('Generator advanced past its resource budget.');
            })();
            $validator = new Validator(['row' => new Required()], limits: $limits);
            $this->assertExceeded($name, fn () => $validator->validate($data));
        }
    }

    public function testBufferPreflightDoesNotDoubleChargeRetainedNodesOrConsumeOverwrittenIterables(): void
    {
        $unused = (static function (): iterable {
            throw new \LogicException('Overwritten iterable was consumed.');
            yield 1;
        })();
        $data = (static function () use ($unused): iterable {
            yield 'row' => $unused;
            yield 'row' => ['x' => 'y'];
        })();
        $context = new RuleContext(
            $data,
            limits: new ValidationLimits(maxInputNodes: 3, maxInputBytes: 8, maxDepth: 1),
        );
        self::assertSame(['row' => ['x' => 'y']], $context->data);
    }

    public function testOverwrittenArraysStillConsumeBufferBudget(): void
    {
        $data = (static function (): iterable {
            yield 'row' => ['a' => 1];
            yield 'row' => ['b' => 2];
            throw new \LogicException('Repeated keys bypassed the buffer budget.');
        })();
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($data, limits: new ValidationLimits(maxInputNodes: 3)));
    }

    public function testReferenceChangesDuringOuterIterationAreCheckedByFinalMaterialization(): void
    {
        $value = 'x';
        $data = (static function () use (&$value): iterable {
            yield 'row' => ['ref' => &$value];
            $value = str_repeat('a', 20);
        })();
        $this->assertExceeded('maxInputBytes', fn () => new RuleContext($data, limits: new ValidationLimits(maxInputBytes: 10)));
    }

    public function testDiscardedArraysSpendTheSameBudgetAcrossNestedIterators(): void
    {
        $afterYield = 0;
        $input = static function () use (&$afterYield): array {
            $generator = static function () use (&$afterYield): iterable {
                yield 'x' => array_fill(0, 6, 1);
                ++$afterYield;
                yield 'x' => 1;
            };
            return [$generator(), $generator(), $generator()];
        };
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($input(), limits: new ValidationLimits(maxInputNodes: 20)));
        self::assertSame(2, $afterYield);
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($input(), limits: new ValidationLimits(maxInputNodes: 26)));
        self::assertSame(5, $afterYield);
        $context = new RuleContext($input(), limits: new ValidationLimits(maxInputNodes: 27));
        self::assertSame(array_fill(0, 3, ['x' => 1]), $context->data);
        self::assertSame(8, $afterYield);
    }

    public function testDiscardedArrayBytesAreChargedAcrossIterators(): void
    {
        $input = static function (): array {
            $generator = static function (): iterable {
                yield 'x' => [str_repeat('v', 8)];
                yield 'x' => 1;
            };
            return [$generator(), $generator(), $generator()];
        };
        $this->assertExceeded('maxInputBytes', fn () => new RuleContext($input(), limits: new ValidationLimits(maxInputBytes: 29)));
        $context = new RuleContext($input(), limits: new ValidationLimits(maxInputBytes: 30));
        self::assertSame(array_fill(0, 3, ['x' => 1]), $context->data);
    }

    public function testRetainedArrayCreditDoesNotCoverNestedIteratorYields(): void
    {
        $input = static function (): iterable {
            yield 'row' => ['a' => ['v' => 7], 'it' => (static function (): iterable {
                yield 'x' => 1;
            })()];
        };
        $context = new RuleContext($input(), limits: new ValidationLimits(maxInputNodes: 5, maxInputBytes: 10));
        self::assertSame(['row' => ['a' => ['v' => 7], 'it' => ['x' => 1]]], $context->data);
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($input(), limits: new ValidationLimits(maxInputNodes: 4)));
    }

    public function testRetainedArrayCreditOnlyCoversObservedSizeAndCannotBeTransferred(): void
    {
        $grow = static function (): iterable {
            $array = ['a' => 1];
            yield 0 => ['ref' => &$array];
            $array = [1, 2, 3];
        };
        self::assertSame([['ref' => [1, 2, 3]]], (new RuleContext($grow(), limits: new ValidationLimits(maxInputNodes: 5)))->data);
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($grow(), limits: new ValidationLimits(maxInputNodes: 4)));
        $shrink = static function (): iterable {
            $array = [1, 2, 3];
            yield 0 => ['ref' => &$array];
            $array = [];
            yield 1 => ['x' => 1];
        };
        self::assertSame([['ref' => []], ['x' => 1]], (new RuleContext($shrink(), limits: new ValidationLimits(maxInputNodes: 7)))->data);
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($shrink(), limits: new ValidationLimits(maxInputNodes: 6)));

        $repeated = static function (): iterable {
            yield '1' => ['x' => 1];
            yield 1 => ['y' => 2];
        };
        self::assertSame([1 => ['y' => 2]], (new RuleContext($repeated(), limits: new ValidationLimits(maxInputNodes: 4)))->data);
        $this->assertExceeded('maxInputNodes', fn () => new RuleContext($repeated(), limits: new ValidationLimits(maxInputNodes: 3)));
    }

    public function testDepthAndStringByteLimitsAreInclusive(): void
    {
        $rule = new Required();
        $validator = new Validator(['x' => $rule], limits: new ValidationLimits(maxDepth: 1));
        self::assertTrue($validator->validate(['x' => ['a' => 1]]));
        $this->assertExceeded('maxDepth', fn () => $validator->validate(['x' => ['a' => []]]));
        $validator = $validator->withLimits(new ValidationLimits(maxInputBytes: 4));
        self::assertTrue($validator->validate(['x' => 'abc']));
        $this->assertExceeded('maxInputBytes', fn () => $validator->validate(['x' => 'abcd']));
        self::assertTrue($validator->withLimits(new ValidationLimits(maxInputBytes: null))->validate(['x' => 'abcd']));
    }

    public function testReusedIterableIsNotReadTwiceButStillCountsAtEachDepth(): void
    {
        $reads = 0;
        $shared = (static function () use (&$reads): iterable {
            ++$reads;
            yield 'leaf' => ['value' => 1];
        })();
        $validator = new Validator(['a' => new Required()], limits: new ValidationLimits(maxDepth: 2));
        $this->assertExceeded('maxDepth', fn () => $validator->validate(['a' => $shared, 'b' => ['child' => $shared]]));
        self::assertSame(1, $reads);
    }

    public function testTraversalIncludesUnruledFieldsAndMissingTargets(): void
    {
        $validator = new Validator(['name' => new Required()], limits: new ValidationLimits(maxTargets: 1));
        self::assertTrue($validator->validate(['name' => 'ok']));
        $this->assertExceeded('maxTargets', fn () => $validator->validate(['name' => 'ok', 'other' => 1]));
        $this->assertExceeded('maxTargets', fn () => $validator->validate(['other' => 1]));
    }

    public function testFinalWildcardDoesNotSpendBudgetOnImpossibleMissingTargets(): void
    {
        $data = ['items' => [['a' => 1], ['b' => 2]]];
        $validator = new Validator(['items.*.*' => new Required()], limits: new ValidationLimits(maxTargets: 5));
        self::assertTrue($validator->validate($data));
        $this->assertExceeded('maxTargets', fn () =>
            $validator->withLimits(new ValidationLimits(maxTargets: 4))->validate($data));

        // A terminal literal still creates required missing-field targets.
        $literal = new Validator(['items.*.name' => new Required()], limits: new ValidationLimits(maxTargets: 5));
        $this->assertExceeded('maxTargets', fn () => $literal->validate($data));
    }

    public function testCompleteWideWildcardRowsDoNotRepeatTheSharedParentTraversal(): void
    {
        $required = new Required();
        $rules = [];
        $row = [];
        for ($i = 0; $i < 50; ++$i) {
            $name = 'f' . $i;
            $rules['rows.*.' . $name] = $required;
            $row[$name] = 1;
        }
        $data = ['rows' => array_fill(0, 1000, $row)];
        $validator = new Validator($rules);
        self::assertTrue($validator->validate($data));
        // 51,001 actual paths + 1,001 shared prefix visits.
        self::assertTrue($validator->withLimits(new ValidationLimits(maxTargets: 52002))->validate($data));
        $this->assertExceeded('maxTargets', fn () =>
            $validator->withLimits(new ValidationLimits(maxTargets: 52001))->validate($data));
    }

    public function testSharedWildcardFrontierIsLazyAndReplayedParentsStillSpendBudget(): void
    {
        $required = new Required();
        $validator = new Validator(['rows.*.a' => $required, 'rows.*.b' => $required]);
        $data = ['rows' => [['b' => 1], ['a' => 1, 'b' => 1], ['a' => 1, 'b' => 1]]];
        // Nine actual paths, then rows, rows.0 and the missing rows.0.a.
        $early = $validator->withLimits(new ValidationLimits(maxTargets: 12))
            ->validate($data, new ValidationOptions(stopOnFirstFailure: true));
        self::assertInstanceOf(Violations::class, $early);
        self::assertSame(['rows.0.a'], array_keys($early->groupByPath()));
        $this->assertExceeded('maxTargets', fn () =>
            $validator->withLimits(new ValidationLimits(maxTargets: 12))->validate($data));

        // Both literal fields are missing from different parents. Replaying
        // the cached parents for b must still charge the two visits.
        $sparse = ['rows' => [['b' => 1], ['a' => 1]]];
        // 5 actual + 3 first prefix + 1 missing a + 2 replay + 1 missing b.
        $result = $validator->withLimits(new ValidationLimits(maxTargets: 12))->validate($sparse);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['rows.0.a', 'rows.1.b'], array_keys($result->groupByPath()));
        $this->assertExceeded('maxTargets', fn () =>
            $validator->withLimits(new ValidationLimits(maxTargets: 11))->validate($sparse));
    }

    public function testPathBudgetIsSharedByTraversalAndRuleEvaluation(): void
    {
        $validator = new Validator(['x' => new Required()], limits: new ValidationLimits(maxPathBytes: 2));
        self::assertTrue($validator->validate(['x' => 'ok']));
        $this->assertExceeded('maxPathBytes', fn () => $validator->withLimits(new ValidationLimits(maxPathBytes: 1))->validate(['x' => 'ok']));
    }

    public function testEvaluationLimitPreventsUnexecutedAlternativesFromBecomingSuccess(): void
    {
        $calls = 0;
        $success = new class($calls) implements RuleInterface {
            public string $name { get => 'success'; }
            public function __construct(private int &$calls) {}
            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                ++$this->calls;
                return true;
            }
        };
        $validator = new Validator(['x' => new OneOf(new Required(), $success)], limits: new ValidationLimits(maxRuleEvaluations: 2));
        $this->assertExceeded('maxRuleEvaluations', fn () => $validator->validate(['x' => '']));
        self::assertSame(0, $calls);
        self::assertTrue($validator->withLimits(new ValidationLimits(maxRuleEvaluations: 3))->validate(['x' => '']));
        self::assertSame(1, $calls);
    }

    public function testAggregateViolationLimitsApplyWithinAndAcrossTargets(): void
    {
        $limits = new ValidationLimits(maxViolations: 1);
        $required = new Required();
        $group = new Validator(['x' => new AllOf($required, $required)], limits: $limits);
        $this->assertExceeded('maxViolations', fn () => $group->validate(['x' => '']));
        $array = new Validator(['x' => new ArrayOf($required)], limits: $limits);
        $this->assertExceeded('maxViolations', fn () => $array->validate(['x' => ['', '']]));
        $separate = new Validator(['x' => $required, 'y' => $required], limits: $limits);
        $this->assertExceeded('maxViolations', fn () => $separate->validate(['x' => '', 'y' => '']));
        self::assertCount(1, $separate->validate(['x' => '', 'y' => ''], new ValidationOptions(stopOnFirstFailure: true)));
        self::assertCount(2, $separate->withLimits(new ValidationLimits(maxViolations: 2))->validate(['x' => '', 'y' => '']));
    }

    public function testAggregateViolationLimitStopsBeforeLaterRulesEvenWhenTheyWouldSucceed(): void
    {
        $calls = [];
        $reject = new \Componenta\Validation\Rule\Callback(
            static function (FieldValue $field, RuleContext $context) use (&$calls): true|Violations {
                $calls[] = $field->path->value;
                return new Violations(new \Componenta\Validation\Error\Violation($field->path, 'custom.rejected'));
            },
        );
        $accept = new \Componenta\Validation\Rule\Callback(
            static function (FieldValue $field, RuleContext $context) use (&$calls): true|Violations {
                $calls[] = 'accepted';
                return true;
            },
        );
        $limits = new ValidationLimits(maxViolations: 1);

        foreach ([
            [new Validator(['x' => new AllOf($reject, $reject, $accept)], limits: $limits), ['x' => 'v'], ['x', 'x']],
            [new Validator(['x' => new OneOf($reject, $reject, $accept)], limits: $limits), ['x' => 'v'], ['x', 'x']],
            [new Validator(['x' => new ArrayOf($reject)], limits: $limits), ['x' => ['a', 'b', 'c']], ['x.0', 'x.1']],
            [new Validator(['a' => $reject, 'b' => $reject, 'c' => $accept], limits: $limits),
                ['a' => 'v', 'b' => 'v', 'c' => 'v'], ['a', 'b']],
        ] as [$validator, $data, $expectedCalls]) {
            $calls = [];
            $this->assertExceeded('maxViolations', static fn () => $validator->validate($data));
            self::assertSame($expectedCalls, $calls);
        }

        // A disjunction may discard failed alternatives in stop-first mode.
        // It must still try later branches, rather than turning rejection
        // of the first alternative into rejection of the whole rule.
        $calls = [];
        $validator = new Validator(['x' => new OneOf($reject, $reject, $accept)], limits: $limits);
        self::assertTrue($validator->validate(['x' => 'v'], new ValidationOptions(stopOnFirstFailure: true)));
        self::assertSame(['x', 'x', 'accepted'], $calls);

        // Exactly the configured number of retained violations is allowed.
        $calls = [];
        $result = (new Validator(['x' => new AllOf($reject, $reject, $accept)],
            limits: new ValidationLimits(maxViolations: 2)))->validate(['x' => 'v']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['x', 'x', 'accepted'], $calls);
        self::assertSame([
            ['x', ['x'], 'custom.rejected', []],
            ['x', ['x'], 'custom.rejected', []],
        ], RuleHarness::metadata($result));
    }

    public function testExactDivisibilityConsumesAnInclusiveSharedWorkBudget(): void
    {
        $rule = new MultipleOf('3');
        $validator = new Validator(['a' => $rule, 'b' => $rule], limits: new ValidationLimits(maxDivisibilityWork: 6));
        self::assertTrue($validator->validate(['a' => '12', 'b' => '15']));
        $this->assertExceeded('maxDivisibilityWork', fn () =>
            $validator->withLimits(new ValidationLimits(maxDivisibilityWork: 5))->validate(['a' => '12', 'b' => '15']));
        self::assertTrue($validator->validate(['a' => '12', 'b' => '15']));

        $decimal = new Validator(['x' => new MultipleOf('0.1')], limits: new ValidationLimits(maxDivisibilityWork: 18));
        self::assertTrue($decimal->validate(['x' => '0.3']));
        $this->assertExceeded('maxDivisibilityWork', fn () => $decimal->validate(['x' => '0.31']));
        $result = $decimal->withLimits(new ValidationLimits(maxDivisibilityWork: null))->validate(['x' => '0.31']);
        self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, $result);
    }

    public function testDivisibilityBudgetCannotTurnUnevaluatedAlternativesIntoSuccess(): void
    {
        $rule = new OneOf(new MultipleOf('3'), new Required());
        $validator = new Validator(['x' => $rule], limits: new ValidationLimits(maxDivisibilityWork: 2));
        $this->assertExceeded('maxDivisibilityWork', fn () => $validator->validate(['x' => '12']));
    }

    public function testIntegerFastPathAndUnsupportedOperandsDoNotSpendDecimalWork(): void
    {
        $validator = new Validator(['x' => new MultipleOf(3)], limits: new ValidationLimits(maxDivisibilityWork: 0));
        self::assertTrue($validator->validate(['x' => 12]));
        self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, $validator->validate(['x' => true]));
        self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, $validator->validate(['x' => 4]));
        $this->assertExceeded('maxDivisibilityWork', fn () => $validator->validate(['x' => '12']));
    }

    public function testDecimalDivisibilityUsesTheValidationWorkPolicyInsteadOfAFixedOperandCeiling(): void
    {
        $divisible = str_repeat('3', 4097);
        $notDivisible = str_repeat('4', 4097);
        $rule = new MultipleOf(3);
        $validator = new Validator(['value' => $rule], limits: new ValidationLimits(maxDivisibilityWork: 4098));

        self::assertTrue($rule($divisible));
        self::assertFalse($rule($notDivisible));
        self::assertTrue($validator->validate(['value' => $divisible]));
        self::assertInstanceOf(\Componenta\Validation\Error\Violations::class,
            $validator->validate(['value' => $notDivisible]));
        $this->assertExceeded('maxDivisibilityWork', fn () =>
            $validator->withLimits(new ValidationLimits(maxDivisibilityWork: 4097))->validate(['value' => $divisible]));
    }

    public function testConfiguredDivisorPreparationIsAlsoBoundedInStandaloneChecks(): void
    {
        $rule = new MultipleOf(str_repeat('7', 4097));
        $this->assertExceeded('maxDivisibilityWork', fn () => $rule('1'));
    }

    public function testLookupBudgetIsSharedAcrossDifferentRulesAndCheckedBeforeIo(): void
    {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::once())->method('exists')->with('id')->willReturn(true);
        $validator = new Validator([
            'x' => new Sequential(new Exists($lookup), new Unique($lookup)),
        ], limits: new ValidationLimits(maxRecordLookups: 1));
        $this->assertExceeded('maxRecordLookups', fn () => $validator->validate(['x' => 'id']));
    }

    public function testInvalidLookupInputsDoNotConsumeIoBudget(): void
    {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::never())->method('exists');
        $context = new RuleContext(limits: new ValidationLimits(maxRecordLookups: 0));
        $field = FieldValue::present(FieldPath::fromString('x'), false);
        self::assertInstanceOf(Violations::class, $context->evaluate(new Exists($lookup), $field));
        self::assertInstanceOf(Violations::class, $context->evaluate(new Unique($lookup), $field));
    }
}
