<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Walker\TraversalBudgetInterface;

/** @internal Mutable counters owned by one validation execution. */
final class ValidationBudget implements TraversalBudgetInterface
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
            self::consume($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
            if (is_string($key)) {
                self::consume($this->inputBytes, strlen($key), $this->limits->maxInputBytes, 'maxInputBytes');
            }
            if (is_string($value)) {
                self::consume($this->inputBytes, strlen($value), $this->limits->maxInputBytes, 'maxInputBytes');
            }
            return;
        }

        if ($credit->chargeNode() !== 0) {
            self::consume($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
        }
        $bytes = $credit->chargeBytes(self::inputBytes($key, $value));
        if ($bytes !== 0) {
            self::consume($this->inputBytes, $bytes, $this->limits->maxInputBytes, 'maxInputBytes');
        }
    }

    /** Charge an observed entry now; retain credit only for the final array value. */
    public function bufferedInput(int|string $key, #[\SensitiveParameter] mixed $value, BufferedInputCredit $credit): void
    {
        $bytes = self::inputBytes($key, $value);
        self::consume($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
        self::consume($this->inputBytes, $bytes, $this->limits->maxInputBytes, 'maxInputBytes');
        $credit->record($bytes);
    }

    private static function inputBytes(int|string $key, #[\SensitiveParameter] mixed $value): int
    {
        return (is_string($key) ? strlen($key) : 0) + (is_string($value) ? strlen($value) : 0);
    }

    public function visit(FieldPath $path): void
    {
        self::consume($this->targets, 1, $this->limits->maxTargets, 'maxTargets');
        self::consume($this->pathBytes, strlen($path->value), $this->limits->maxPathBytes, 'maxPathBytes');
    }

    public function evaluate(string $path): void
    {
        self::consume($this->evaluations, 1, $this->limits->maxRuleEvaluations, 'maxRuleEvaluations');
        self::consume($this->pathBytes, strlen($path), $this->limits->maxPathBytes, 'maxPathBytes');
    }

    public function recordLookup(): void
    {
        self::consume($this->lookups, 1, $this->limits->maxRecordLookups, 'maxRecordLookups');
    }

    public function comparePair(): void
    {
        self::consume($this->comparisons, 1, $this->limits->maxPairwiseComparisons, 'maxPairwiseComparisons');
    }

    /** Conservative work estimate for exact decimal divisibility, not a precision limit. */
    public function divisibility(#[\SensitiveParameter] mixed $value, int|float|string $divisor): void
    {
        $limit = $this->limits->maxDivisibilityWork;
        if ($limit === null || (is_int($value) && is_int($divisor))
            || (!is_int($value) && !is_float($value) && !is_string($value))
            || (is_float($value) && !is_finite($value))) {
            return;
        }

        $left = self::numericWidth($value);
        $right = self::numericWidth($divisor);
        // Long division and divisor preparation can scale with both widths.
        // Check the product before multiplication to avoid native overflow.
        $remaining = intdiv($limit - $this->divisibilityWork, $right);
        if ($right > $remaining || $left > $remaining - $right) {
            throw new ValidationLimitExceeded('maxDivisibilityWork');
        }
        $this->divisibilityWork += ($left + $right) * $right;
    }

    private static function numericWidth(int|float|string $value): int
    {
        // Binary64 shortest-round-trip decimal text fits within this bound.
        return is_float($value) ? 32 : max(1, strlen((string) $value));
    }

    public function checkViolations(int $count): void
    {
        self::check($count, $this->limits->maxViolations, 'maxViolations');
    }

    private static function consume(int &$used, int $amount, ?int $limit, string $name): void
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
