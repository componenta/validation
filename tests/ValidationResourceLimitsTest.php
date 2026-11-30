<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\ArrayOf;
use Componenta\Validation\Rule\Exists;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFailure;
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

    public function testNegativeLimitIsConfigurationError(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ValidationLimits(maxDepth: -1);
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
        $this->assertExceeded('maxInputNodes', fn () => $validator->validate($data, Context::stopOnFirstFailure()));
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
            public function validate(FieldValue $field, RuleContext $context): true|RuleFailure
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
        self::assertCount(1, $separate->validate(['x' => '', 'y' => ''], Context::stopOnFirstFailure()));
        self::assertCount(2, $separate->withLimits(new ValidationLimits(maxViolations: 2))->validate(['x' => '', 'y' => '']));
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
        self::assertInstanceOf(RuleFailure::class, $context->evaluate(new Exists($lookup), $field));
        self::assertInstanceOf(RuleFailure::class, $context->evaluate(new Unique($lookup), $field));
    }
}
