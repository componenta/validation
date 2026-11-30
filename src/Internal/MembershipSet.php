<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\RuleBudgetInterface;
use Componenta\Validation\WorkType;

/** @internal Stable membership configuration with lazy, derived search and diagnostic state. */
final class MembershipSet
{
    // Native linear search is cheaper to prepare for small scalar lists.
    private const int MIN_INDEX_SIZE = 32;

    /** @var array<array-key, mixed> */
    public readonly array $values;
    /** @var array<string, true>|null */
    private ?array $index = null;
    /** @var array<array-key, array<array-key, mixed>>|null */
    private ?array $arrays = null;
    private ?MembershipLabel $label = null;

    /** @param array<array-key, mixed> $values */
    public function __construct(
        #[\SensitiveParameter] array $values,
        public readonly bool $strict,
    ) {
        $this->values = ValidationData::snapshotArray($values);
    }

    /** The caller supplies an acyclic array snapshot or a checked standalone value. */
    public function contains(#[\SensitiveParameter] mixed $value, ?RuleBudgetInterface $budget = null): bool
    {
        if (!$this->strict) {
            $budget ??= new ValidationBudget();
            foreach ($this->values as $candidate) {
                $budget->consume(WorkType::PairwiseComparison);
                if ($value == $candidate) {
                    return true;
                }
            }
            return false;
        }

        if (is_array($value)) {
            $budget ??= new ValidationBudget();
            // Scalar candidates cannot match an array strictly. Retain the
            // original array identities and compare only possible matches.
            $this->arrays ??= array_filter($this->values, is_array(...));
            foreach ($this->arrays as $candidate) {
                $budget->consume(WorkType::PairwiseComparison);
                if ($value === $candidate) {
                    return true;
                }
            }
            return false;
        }

        if (count($this->values) < self::MIN_INDEX_SIZE) {
            return in_array($value, $this->values, true);
        }

        $key = StrictIdentityKey::of($value);
        if ($key === null) {
            return false; // NAN
        }
        if ($this->index === null) {
            $index = [];
            foreach ($this->values as $candidate) {
                $candidateKey = StrictIdentityKey::of($candidate);
                if ($candidateKey !== null) {
                    $index[$candidateKey] = true;
                }
            }
            $this->index = $index;
        }
        return isset($this->index[$key]);
    }

    public function describe(): string
    {
        return ($this->label ??= new MembershipLabel($this->values))->value();
    }
}
