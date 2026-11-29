<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/**
 * @internal Prefix trie for the stable rule set of one traversal.
 * A literal '*' and a wildcard occupy different edges.
 */
final class RulePathPrefixIndex
{
    /** @var array<array-key, self> */
    private array $literals = [];
    private ?self $wildcard = null;

    /** @param non-empty-list<string|null> $segments */
    public function insert(array $segments): void
    {
        $node = $this;
        foreach ($segments as $segment) {
            $node = $segment === null
                ? ($node->wildcard ??= new self())
                : ($node->literals[$segment] ??= new self());
        }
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
