<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Exception\ValidationLimitExceededInterface;

/** A rule's limited access to the shared budget of its validation run. */
interface RuleBudgetInterface
{
    /**
     * Charge work before execution. Zero is allowed; negative units are invalid.
     * @throws \InvalidArgumentException When units are negative.
     * @throws ValidationLimitExceededInterface When the remaining budget is insufficient.
     */
    public function consume(WorkType $type, int $units = 1): void;

    /** Remaining units, or null if this category has no configured limit. */
    public function remaining(WorkType $type): ?int;

    /**
     * Check the size of one aggregate, without consuming a cumulative quota.
     * @throws \InvalidArgumentException When count is negative.
     * @throws ValidationLimitExceededInterface When the aggregate exceeds the limit.
     */
    public function checkViolationCount(int $count): void;
}
