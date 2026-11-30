<?php

declare(strict_types=1);

namespace Componenta\Validation;

use InvalidArgumentException;

/** Per-validation resource policy. Null disables an individual limit. */
final readonly class ValidationLimits
{
    public function __construct(
        public ?int $maxDepth = 64,
        public ?int $maxInputNodes = 100000,
        public ?int $maxInputBytes = 16777216,
        public ?int $maxTargets = 100000,
        public ?int $maxPathBytes = 16777216,
        public ?int $maxRuleEvaluations = 100000,
        public ?int $maxViolations = 10000,
        public ?int $maxRecordLookups = 1000,
        public ?int $maxPairwiseComparisons = 1000000,
        public ?int $maxDivisibilityWork = 16777216,
    ) {
        foreach (get_object_vars($this) as $name => $limit) {
            if ($limit !== null && $limit < 0) {
                throw new InvalidArgumentException('Validation limit ' . $name . ' must be nonnegative or null.');
            }
        }
    }
}
