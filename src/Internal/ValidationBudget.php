<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\ValidationLimits;

/** @internal Mutable counters owned by one validation execution. */
final class ValidationBudget
{
    private int $inputNodes = 0;
    private int $inputBytes = 0;
    private int $targets = 0;
    private int $pathBytes = 0;
    private int $evaluations = 0;
    private int $lookups = 0;
    private int $comparisons = 0;

    public function __construct(private readonly ValidationLimits $limits = new ValidationLimits()) {}

    public function checkDepth(int $depth): void
    {
        self::check($depth, $this->limits->maxDepth, 'maxDepth');
    }

    public function input(int|string $key, #[\SensitiveParameter] mixed $value): void
    {
        self::consume($this->inputNodes, 1, $this->limits->maxInputNodes, 'maxInputNodes');
        if (is_string($key)) {
            self::consume($this->inputBytes, strlen($key), $this->limits->maxInputBytes, 'maxInputBytes');
        }
        if (is_string($value)) {
            self::consume($this->inputBytes, strlen($value), $this->limits->maxInputBytes, 'maxInputBytes');
        }
    }

    public function target(string $path): void
    {
        self::consume($this->targets, 1, $this->limits->maxTargets, 'maxTargets');
        self::consume($this->pathBytes, strlen($path), $this->limits->maxPathBytes, 'maxPathBytes');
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
