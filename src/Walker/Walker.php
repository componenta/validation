<?php

declare(strict_types=1);

namespace Componenta\Validation\Walker;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\RulePathMatcher;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use Generator;

/** Walks actual and missing values for exact and wildcard rule paths. */
final class Walker implements WalkerInterface
{
    public function walk(#[\SensitiveParameter] array $data, RuleCollectorInterface $rules, TraversalBudgetInterface $budget): Generator
    {
        // External collections are snapshotted once. Traversal never depends on
        // changes to the caller's mapping after iteration has begun.
        $rules = $rules instanceof Rules ? $rules : new Rules($rules->toArray());
        $yieldedPaths = [];
        $matcher = null;

        yield from $this->walkData($data, $rules, null, $yieldedPaths, $matcher, $budget);

        foreach (array_keys($rules->toArray()) as $pattern) {
            $pattern = (string) $pattern;
            // Concrete paths always escape literal stars, so a pattern
            // already observed verbatim cannot contain an unbound wildcard.
            if (isset($yieldedPaths[$pattern])) {
                continue;
            }
            $segments = $matcher?->segments($pattern) ?? PathSyntax::parse($pattern, true);
            // A final wildcard only matches existing keys; it cannot synthesize
            // any missing target, regardless of earlier segments.
            if ($segments[array_key_last($segments)] === null) {
                continue;
            }

            yield from $this->walkMissingPattern(
                $data,
                $segments,
                0,
                null,
                $rules,
                $yieldedPaths,
                $matcher,
                $budget,
            );
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @param RuleCollectorInterface<RuleInterface> $rules
     * @param array<array-key, true> $yieldedPaths
     * @return Generator<int, Target>
     */
    private function walkData(
        #[\SensitiveParameter] array $data,
        RuleCollectorInterface $rules,
        ?FieldPath $parentPath,
        array &$yieldedPaths,
        ?RulePathMatcher &$matcher,
        TraversalBudgetInterface $budget,
    ): Generator
    {
        foreach ($data as $key => $value) {
            $field = (string) $key;
            $concrete = $parentPath?->child($field) ?? FieldPath::fromSegments([$field]);
            $path = (string) $concrete;
            $budget->visit($concrete);
            $rule = $this->resolveRule($concrete, $rules, $matcher);
            $yieldedPaths[$path] = true;

            // Containers that only lead to descendant rules are traversal nodes,
            // not validation targets of their own. This preserves strict
            // SKIP_MISSING_RULES=false behavior for paths such as items.*.sku.
            if ($rule !== null
                || !is_array($value)
                || !($matcher ??= new RulePathMatcher($rules))->hasDescendant($concrete)
            ) {
                yield new Target(FieldValue::fromSnapshot($concrete, $value), $rule);
            }

            if (is_array($value)) {
                yield from $this->walkData($value, $rules, $concrete, $yieldedPaths, $matcher, $budget);
            }
        }
    }

    /**
     * @param non-empty-list<string|null> $segments
     * @param RuleCollectorInterface<RuleInterface> $rules
     * @param array<array-key, true> $yieldedPaths
     * @return Generator<int, Target>
     */
    private function walkMissingPattern(
        #[\SensitiveParameter] mixed $value,
        array $segments,
        int $index,
        ?FieldPath $parentPath,
        RuleCollectorInterface $rules,
        array &$yieldedPaths,
        ?RulePathMatcher &$matcher,
        TraversalBudgetInterface $budget,
    ): Generator {
        if (!array_key_exists($index, $segments)) {
            return;
        }
        $segment = $segments[$index];

        $last = $index === count($segments) - 1;

        if ($segment === null) {
            if ($last || !is_array($value)) {
                return;
            }

            foreach ($value as $key => $child) {
                $path = $parentPath?->child($key) ?? FieldPath::fromSegments([$key]);
                $budget->visit($path);
                yield from $this->walkMissingPattern(
                    $child,
                    $segments,
                    $index + 1,
                    $path,
                    $rules,
                    $yieldedPaths,
                    $matcher,
                    $budget,
                );
            }

            return;
        }

        if (is_array($value) && array_key_exists($segment, $value)) {
            if (!$last) {
                $path = $parentPath?->child($segment) ?? FieldPath::fromSegments([$segment]);
                $budget->visit($path);
                yield from $this->walkMissingPattern(
                    $value[$segment],
                    $segments,
                    $index + 1,
                    $path,
                    $rules,
                    $yieldedPaths,
                    $matcher,
                    $budget,
                );
            }

            return;
        }

        $remaining = array_slice($segments, $index);
        if (in_array(null, $remaining, true)) {
            return;
        }

        $missing = FieldPath::fromSegments([...($parentPath?->segments ?? []), ...$remaining]);
        $missingPath = $missing->value;

        if (isset($yieldedPaths[$missingPath])) {
            return;
        }

        $budget->visit($missing);
        $yieldedPaths[$missingPath] = true;
        yield new Target(
            FieldValue::missing($missing),
            $this->resolveRule($missing, $rules, $matcher),
        );
    }

    /**
     * @param RuleCollectorInterface<RuleInterface> $rules
     */
    private function resolveRule(
        FieldPath $path,
        RuleCollectorInterface $rules,
        ?RulePathMatcher &$matcher,
    ): ?RuleInterface {
        $exact = $rules->get($path);
        if ($exact !== null) {
            return $exact;
        }

        $matcher ??= new RulePathMatcher($rules);

        return $matcher->resolveWildcard($path);
    }
}
