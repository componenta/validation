<?php

declare(strict_types=1);

namespace Componenta\Validation\Walker;

use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;

/**
 * Walker interface for traversing data structure with validation rules.
 *
 * Walks through input data and matches it against validation rules,
 * supporting nested structures and wildcard patterns.
 */
interface WalkerInterface
{
    /**
     * Walk through data applying validation rules.
     *
     * Traverses input data structure and yields validation targets
     * containing field paths, values, and corresponding rules.
     * Supports wildcards for array validation.
     *
     * @param array<array-key, mixed> $data Materialized, reference-free input snapshot
     * @param RuleCollectorInterface<RuleInterface> $rules Validation rules (supports wildcards)
     * @param TraversalBudgetInterface $budget Shared run budget; charge each visited path before processing it, including intermediate and missing paths. Repeated work is charged again.
     * @return iterable<Target> Validation targets (field path, value, rule)
     */
    public function walk(#[\SensitiveParameter] array $data, RuleCollectorInterface $rules, TraversalBudgetInterface $budget): iterable;
}
