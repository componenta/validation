<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Walker\TraversalBudgetInterface;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** Read-only execution snapshot. Input object/resource identities remain borrowed. */
final class RuleContext
{
    /** @var array<array-key, mixed> */
    public readonly array $data;

    /** @var array<string, mixed> Application-provided attributes only. */
    public readonly array $attributes;

    public readonly bool $stopOnFirstFailure;

    private bool $initialized = false;
    private History $historyValue;
    private readonly DateTimeImmutable $referenceTime;
    private readonly ValidationBudget $executionBudget;

    public RuleBudgetInterface $budget {
        get => $this->executionBudget;
    }

    public History $history {
        get => $this->historyValue;
    }

    public DateTimeImmutable $now {
        get => DateTimeImmutable::createFromInterface($this->referenceTime);
    }

    /**
     * Construct a standalone context or the initial snapshot of one validation.
     * Iterables are materialized once; subsequent field snapshots share this data.
     *
     * @param iterable<mixed, mixed> $data
     * @param array<array-key, mixed> $attributes
     */
    public function __construct(
        #[\SensitiveParameter] iterable $data = [],
        bool $stopOnFirstFailure = false,
        #[\SensitiveParameter] array $attributes = [],
        ?DateTimeInterface $now = null,
        ValidationLimits $limits = new ValidationLimits(),
    ) {
        if ($this->initialized) {
            throw new \LogicException('Rule context is already initialized.');
        }
        $ownedAttributes = [];
        foreach ($attributes as $key => $value) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Context attribute names must be strings.');
            }
            $ownedAttributes[$key] = $value;
        }
        // Reject malformed metadata before consuming a potentially one-shot
        // input. Prepare both snapshots before assigning readonly state.
        $ownedAttributes = ValidationData::snapshotArray($ownedAttributes);
        // Snapshot the run's time before advancing any application iterator.
        $referenceTime = $now === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : DateTimeImmutable::createFromInterface($now);
        $budget = new ValidationBudget($limits);
        $ownedData = ValidationData::materialize($data, $budget);
        $this->executionBudget = $budget;
        $this->data = $ownedData;
        $this->attributes = $ownedAttributes;
        $this->stopOnFirstFailure = $stopOnFirstFailure;
        $this->historyValue = new History();
        $this->referenceTime = $referenceTime;
        $this->initialized = true;
    }

    /** @internal Validator provides the history of completed top-level evaluations. */
    public function forHistory(History $history): self
    {
        $next = clone $this;
        $next->historyValue = $history;
        return $next;
    }

    /** Evaluate a child rule using the same execution budget, without advancing history. */
    public function evaluate(RuleInterface $rule, #[\SensitiveParameter] FieldValue $field): true|Violations
    {
        $this->executionBudget->evaluate($field->path->value);
        $result = $rule->validate($field, $this);
        if ($result !== true) {
            $this->executionBudget->checkViolationCount(count($result->items));
        }
        return $result;
    }

    /** @internal Validator passes the shared run budget to the walker. */
    public function traversalBudget(): TraversalBudgetInterface
    {
        return $this->executionBudget;
    }

    public function resolve(string|FieldPath $path, ?FieldPath $relativeTo = null): FieldValue
    {
        return FieldResolver::resolveSnapshot($this->data, $path, $relativeTo);
    }

    public function __debugInfo(): array
    {
        return ['history' => $this->history];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Rule execution contexts cannot be serialized.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new \LogicException('Rule execution contexts cannot be unserialized.');
    }
}
