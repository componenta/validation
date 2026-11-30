<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Rule\RuleInterface;

/**
 * @internal Prefix trie for the stable rule set of one traversal.
 * A literal '*' and a wildcard occupy different edges.
 */
final class RulePathPrefixIndex
{
    /** @var array<array-key, self> */
    private array $literals = [];
    private ?self $wildcard = null;

    /** @var array{RuleInterface, int, int}|null Rule, specificity, declaration order. */
    private ?array $candidate = null;

    /** @param non-empty-list<string|null> $segments */
    public function insert(array $segments, RuleInterface $rule, int $order): void
    {
        $node = $this;
        $specificity = 0;
        foreach ($segments as $segment) {
            if ($segment === null) {
                $node = $node->wildcard ??= new self();
            } else {
                $node = $node->literals[$segment] ??= new self();
                ++$specificity;
            }
        }
        // Exact rules are handled by the collection's direct lookup. Only
        // wildcard patterns participate in the specificity competition.
        if ($specificity < count($segments)) {
            $node->candidate = [$rule, $specificity, $order];
        }
    }

    /** @param non-empty-list<string> $segments */
    public function resolveWildcard(array $segments): ?RuleInterface
    {
        $best = null;
        $this->find($segments, 0, count($segments), $best);
        return $best[0] ?? null;
    }

    /** @param list<string> $segments
     * @param array{RuleInterface, int, int}|null $best
     */
    private function find(array $segments, int $offset, int $length, ?array &$best): void
    {
        if ($offset === $length) {
            $candidate = $this->candidate;
            if ($candidate !== null && ($best === null || $candidate[1] > $best[1]
                || ($candidate[1] === $best[1] && $candidate[2] < $best[2]))) {
                $best = $candidate;
            }
            return;
        }

        $literal = $this->literals[$segments[$offset]] ?? null;
        $literal?->find($segments, $offset + 1, $length, $best);
        $this->wildcard?->find($segments, $offset + 1, $length, $best);
    }

    /** @param non-empty-list<string> $segments */
    public function hasDescendant(array $segments): bool
    {
        return $this->matchesPrefix($segments, 0, count($segments));
    }

    /** @param list<string> $segments */
    private function matchesPrefix(array $segments, int $offset, int $length): bool
    {
        if ($offset === $length) {
            // A rule ending exactly at the current field is not a descendant.
            return $this->literals !== [] || $this->wildcard !== null;
        }

        $literal = $this->literals[$segments[$offset]] ?? null;
        return ($literal !== null && $literal->matchesPrefix($segments, $offset + 1, $length))
            || ($this->wildcard !== null && $this->wildcard->matchesPrefix($segments, $offset + 1, $length));
    }
}
