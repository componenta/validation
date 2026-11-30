<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\RuleBudgetInterface;
use Componenta\Validation\WorkType;
use InvalidArgumentException;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Walker\TraversalBudgetInterface;

/** @internal Mutable counters owned by one validation execution. */
final class ValidationBudget implements TraversalBudgetInterface, RuleBudgetInterface
{
    private int $inputNodes = 0;
    private int $inputBytes = 0;
    private int $targets = 0;
    private int $pathBytes = 0;
    private int $evaluations = 0;
    private int $lookups = 0;
    private int $comparisons = 0;
    private int $divisibilityWork = 0;

    public function __construct(private readonly ValidationLimits $limits = new ValidationLimits()) {}

    public function checkDepth(int $depth): void
    {
        self::check($depth, $this->limits->maxDepth, 'maxDepth');
    }

    public function input(int|string $key, #[\SensitiveParameter] mixed $value, ?BufferedInputCredit $credit = null): void
    {
        if ($credit === null) {
            self::spend($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
            if (is_string($key)) {
                self::spend($this->inputBytes, strlen($key), $this->limits->maxInputBytes, 'maxInputBytes');
            }
            if (is_string($value)) {
                self::spend($this->inputBytes, strlen($value), $this->limits->maxInputBytes, 'maxInputBytes');
            }
            return;
        }

        if ($credit->chargeNode() !== 0) {
            self::spend($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
        }
        $bytes = $credit->chargeBytes(self::inputBytes($key, $value));
        if ($bytes !== 0) {
            self::spend($this->inputBytes, $bytes, $this->limits->maxInputBytes, 'maxInputBytes');
        }
    }

    /** Charge an observed entry now; retain credit only for the final array value. */
    public function bufferedInput(int|string $key, #[\SensitiveParameter] mixed $value, BufferedInputCredit $credit): void
    {
        $bytes = self::inputBytes($key, $value);
        self::spend($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
        self::spend($this->inputBytes, $bytes, $this->limits->maxInputBytes, 'maxInputBytes');
        $credit->record($bytes);
    }

    private static function inputBytes(int|string $key, #[\SensitiveParameter] mixed $value): int
    {
        return (is_string($key) ? strlen($key) : 0) + (is_string($value) ? strlen($value) : 0);
    }

    public function visit(FieldPath $path): void
    {
        self::spend($this->targets, 1, $this->limits->maxTargets, 'maxTargets');
        self::spend($this->pathBytes, strlen($path->value), $this->limits->maxPathBytes, 'maxPathBytes');
    }

    public function evaluate(string $path): void
    {
        self::spend($this->evaluations, 1, $this->limits->maxRuleEvaluations, 'maxRuleEvaluations');
        self::spend($this->pathBytes, strlen($path), $this->limits->maxPathBytes, 'maxPathBytes');
    }

    public function consume(WorkType $type, int $units = 1): void
    {
        if ($units < 0) {
            throw new InvalidArgumentException('Validation work units must be nonnegative.');
        }

        match ($type) {
            WorkType::RecordLookup => self::spend($this->lookups, $units, $this->limits->maxRecordLookups, 'maxRecordLookups'),
            WorkType::PairwiseComparison => self::spend($this->comparisons, $units, $this->limits->maxPairwiseComparisons, 'maxPairwiseComparisons'),
            WorkType::Divisibility => self::spend($this->divisibilityWork, $units, $this->limits->maxDivisibilityWork, 'maxDivisibilityWork'),
        };
    }

    public function remaining(WorkType $type): ?int
    {
        [$limit, $used] = match ($type) {
            WorkType::RecordLookup => [$this->limits->maxRecordLookups, $this->lookups],
            WorkType::PairwiseComparison => [$this->limits->maxPairwiseComparisons, $this->comparisons],
            WorkType::Divisibility => [$this->limits->maxDivisibilityWork, $this->divisibilityWork],
        };
        return $limit === null ? null : $limit - $used;
    }

    public function checkViolationCount(int $count): void
    {
        if ($count < 0) {
            throw new InvalidArgumentException('Validation violation count must be nonnegative.');
        }
        self::check($count, $this->limits->maxViolations, 'maxViolations');
    }

    private static function spend(int &$used, int $amount, ?int $limit, string $name): void
    {
        if ($limit === null) {
            return;
        }
        // Subtract first so even the maximum native integer cannot overflow.
        if ($amount > $limit - $used) {
            throw new ValidationLimitExceeded($name);
        }
        $used += $amount;
    }

    private static function check(int $used, ?int $limit, string $name): void
    {
        if ($limit !== null && $used > $limit) {
            throw new ValidationLimitExceeded($name);
        }
    }
}
