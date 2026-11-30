<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;

/** @internal Matches rule paths during one traversal. */
final class RulePathMatcher
{
    // Small depth buckets are cheaper to scan than to walk a trie.
    private const int MAX_LINEAR_CANDIDATES = 4;

    /** @var array<array-key, non-empty-list<string|null>> */
    private array $segments = [];

    /** @var array<string, array<int, string>> */
    private array $literals = [];

    /** @var array<int, array<array-key, RuleInterface>>|null */
    private ?array $wildcardsByDepth = null;

    private ?RulePathPrefixIndex $descendants = null;

    /** @param RuleCollectorInterface<RuleInterface> $rules */
    public function __construct(private readonly RuleCollectorInterface $rules) {}

    /** @return non-empty-list<string|null> */
    public function segments(string $pattern): array
    {
        return $this->segments[$pattern] ??= PathSyntax::parse($pattern, true);
    }

    public function resolveWildcard(FieldPath $path): ?RuleInterface
    {
        // Only the built-in collection guarantees stable rule membership for the entire walk.
        $index = $this->rules instanceof Rules ? ($this->wildcardsByDepth ??= $this->indexWildcards()) : null;
        if ($index === []) {
            return null;
        }

        $pathSegments = $path->segments;
        $depth = count($pathSegments);
        $candidates = $index === null ? $this->rules->toArray() : ($index[$depth] ?? []);
        if ($index !== null && count($candidates) > self::MAX_LINEAR_CANDIDATES) {
            return ($this->descendants ??= $this->indexDescendants())->resolveWildcard($pathSegments);
        }
        $best = null;
        $bestSpecificity = -1;

        foreach ($candidates as $pattern => $rule) {
            $pattern = (string) $pattern;
            if ($index === null && (!in_array(null, $this->segments($pattern), true) || count($this->segments($pattern)) !== $depth)) {
                continue;
            }

            $literals = $this->literals[$pattern] ??= array_filter($this->segments($pattern), static fn (?string $segment): bool => $segment !== null);
            $specificity = count($literals);
            if ($specificity <= $bestSpecificity) {
                continue;
            }

            foreach ($literals as $position => $segment) {
                if ($segment !== $pathSegments[$position]) {
                    continue 2;
                }
            }

            $best = $rule;
            $bestSpecificity = $specificity;
        }

        return $best;
    }

    public function hasDescendant(FieldPath $path): bool
    {
        $pathSegments = $path->segments;
        if ($this->rules instanceof Rules) {
            return ($this->descendants ??= $this->indexDescendants())->hasDescendant($pathSegments);
        }
        $depth = count($pathSegments);

        // External collectors may change their membership between yields.
        foreach (array_keys($this->rules->toArray()) as $pattern) {
            $patternSegments = $this->segments((string) $pattern);
            if (count($patternSegments) <= $depth) {
                continue;
            }

            foreach ($pathSegments as $index => $segment) {
                if ($patternSegments[$index] !== null && $patternSegments[$index] !== $segment) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }

    private function indexDescendants(): RulePathPrefixIndex
    {
        $index = new RulePathPrefixIndex();
        $order = 0;
        foreach ($this->rules->toArray() as $pattern => $rule) {
            $index->insert($this->segments((string) $pattern), $rule, $order++);
        }
        return $index;
    }

    /** @return array<int, array<array-key, RuleInterface>> */
    private function indexWildcards(): array
    {
        $index = [];
        foreach ($this->rules->toArray() as $pattern => $rule) {
            $pattern = (string) $pattern;
            if (in_array(null, $this->segments($pattern), true)) {
                $index[count($this->segments($pattern))][$pattern] = $rule;
            }
        }

        return $index;
    }
}
