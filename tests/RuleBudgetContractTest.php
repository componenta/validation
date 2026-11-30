<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\DivisibilityWork;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\WorkType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleBudgetContractTest extends TestCase
{
    #[DataProvider('workTypes')]
    public function testSeparateQuotasAreInclusiveAndFailedChargesAreAtomic(WorkType $type, string $limit): void
    {
        $context = new RuleContext(limits: new ValidationLimits(
            maxRecordLookups: 3, maxPairwiseComparisons: 3, maxDivisibilityWork: 3,
        ));
        $budget = $context->budget;
        self::assertSame(3, $budget->remaining($type));
        $budget->consume($type, 0);
        $budget->consume($type, 2);
        try {
            $budget->consume($type, PHP_INT_MAX);
            self::fail('Oversized work charge accepted.');
        } catch (ValidationLimitExceeded $exception) {
            self::assertSame($limit, $exception->limit);
        }
        self::assertSame(1, $budget->remaining($type));
        $budget->consume($type);
        self::assertSame(0, $budget->remaining($type));
        foreach (WorkType::cases() as $other) {
            if ($other !== $type) {
                self::assertSame(3, $budget->remaining($other));
            }
        }
        $this->expectException(ValidationLimitExceeded::class);
        $budget->consume($type);
    }

    public static function workTypes(): iterable
    {
        yield [WorkType::RecordLookup, 'maxRecordLookups'];
        yield [WorkType::PairwiseComparison, 'maxPairwiseComparisons'];
        yield [WorkType::Divisibility, 'maxDivisibilityWork'];
    }

    public function testUnlimitedQuotaDoesNotOverflowAndRejectsNegativeCharges(): void
    {
        $budget = (new RuleContext(limits: new ValidationLimits(maxRecordLookups: null)))->budget;
        $budget->consume(WorkType::RecordLookup, PHP_INT_MAX);
        $budget->consume(WorkType::RecordLookup, PHP_INT_MAX);
        self::assertNull($budget->remaining(WorkType::RecordLookup));
        $this->expectException(InvalidArgumentException::class);
        $budget->consume(WorkType::RecordLookup, -1);
    }

    public function testAggregateCheckDoesNotConsumeQuota(): void
    {
        $budget = (new RuleContext(limits: new ValidationLimits(maxViolations: 2)))->budget;
        $budget->checkViolationCount(2);
        $budget->checkViolationCount(2);
        $budget->checkViolationCount(0);
        $this->expectException(ValidationLimitExceeded::class);
        $budget->checkViolationCount(3);
    }

    public function testAggregateCheckRejectsNegativeCount(): void
    {
        $budget = (new RuleContext(limits: new ValidationLimits(maxViolations: null)))->budget;
        $this->expectException(InvalidArgumentException::class);
        $budget->checkViolationCount(-1);
    }

    public function testDivisibilityCostUsesRemainingBudgetAndDoesNotChargeOnFailure(): void
    {
        $budget = (new RuleContext(limits: new ValidationLimits(maxDivisibilityWork: 7)))->budget;
        DivisibilityWork::charge($budget, '12', 3);
        self::assertSame(4, $budget->remaining(WorkType::Divisibility));
        try {
            DivisibilityWork::charge($budget, '123', '12');
            self::fail('Expensive division was permitted.');
        } catch (ValidationLimitExceeded $exception) {
            self::assertSame('maxDivisibilityWork', $exception->limit);
        }
        self::assertSame(4, $budget->remaining(WorkType::Divisibility));
        DivisibilityWork::charge($budget, 12, 3);
        self::assertSame(4, $budget->remaining(WorkType::Divisibility));
    }

    public function testChildEvaluationsShareBudgetWithCaller(): void
    {
        $context = new RuleContext(limits: new ValidationLimits(maxRecordLookups: 2));
        $field = FieldValue::present(FieldPath::fromString('x'), 'value');
        $rule = new Callback(static function (FieldValue $field, RuleContext $context): true|RuleFailure {
            $context->budget->consume(WorkType::RecordLookup);
            return true;
        });
        self::assertTrue($context->evaluate($rule, $field));
        self::assertTrue($context->evaluate($rule, $field));
        self::assertSame(0, $context->budget->remaining(WorkType::RecordLookup));
        $this->expectException(ValidationLimitExceeded::class);
        $context->evaluate($rule, $field);
    }
}
