<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Rule\RuleFailure;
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

    /** @var array<array-key, RuleInterface> */
    public readonly array $rules;

    public readonly bool $stopOnFirstFailure;

    private History $historyValue;
    private string $ruleNameValue;
    private readonly DateTimeImmutable $referenceTime;
    private readonly ValidationBudget $budget;

    public History $history {
        get => $this->historyValue;
    }

    public string $ruleName {
        get => $this->ruleNameValue;
    }

    public DateTimeImmutable $now {
        get => DateTimeImmutable::createFromInterface($this->referenceTime);
    }

    /**
     * Construct a standalone context or the initial snapshot of one validation.
     * Iterables are materialized once; subsequent field snapshots share this data.
     *
     * @param iterable<array-key, mixed> $data
     * @param array<string, mixed> $attributes
     * @param array<array-key, RuleInterface> $rules
     */
    public function __construct(
        #[\SensitiveParameter] iterable $data = [],
        History $history = new History(),
        bool $stopOnFirstFailure = false,
        string $ruleName = '',
        #[\SensitiveParameter] array $attributes = [],
        array $rules = [],
        ?DateTimeInterface $now = null,
        ValidationLimits $limits = new ValidationLimits(),
    ) {
        if (isset($this->data)) {
            throw new \LogicException('Rule context is already initialized.');
        }
        $ownedAttributes = [];
        foreach ($attributes as $key => $value) {
            if (!is_string($key)) {
                throw new InvalidArgumentException('Context attribute names must be strings.');
            }
            $ownedAttributes[$key] = $value;
        }
        $ownedRules = [];
        foreach ($rules as $key => $rule) {
            if (!$rule instanceof RuleInterface) {
                throw new InvalidArgumentException('Invalid context rule.');
            }
            $ownedRules[$key] = $rule;
        }
        // Reject malformed metadata before consuming a potentially one-shot
        // input. Prepare both snapshots before assigning readonly state.
        $ownedAttributes = ValidationData::snapshotArray($ownedAttributes);
        $budget = new ValidationBudget($limits);
        $ownedData = ValidationData::materialize($data, $budget);
        $this->budget = $budget;
        $this->data = $ownedData;
        $this->attributes = $ownedAttributes;
        $this->rules = $ownedRules;
        $this->stopOnFirstFailure = $stopOnFirstFailure;
        $this->historyValue = $history;
        $this->ruleNameValue = $ruleName;
        $this->referenceTime = $now === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : DateTimeImmutable::createFromInterface($now);
    }

    /** @internal Validator alone selects the next top-level rule and history. */
    public function forRule(History $history, string $ruleName): self
    {
        $next = clone $this;
        $next->historyValue = $history;
        $next->ruleNameValue = $ruleName;
        return $next;
    }

    /** Evaluate a child rule using the same execution budget, without advancing history. */
    public function evaluate(RuleInterface $rule, FieldValue $field): true|RuleFailure
    {
        $this->budget->evaluate($field->path->value);
        $result = $rule->validate($field, $this);
        if ($result !== true) {
            $this->budget->checkViolations(count($result->violations));
        }
        return $result;
    }

    /** @internal Bound an aggregate before copying child violations into it. */
    public function checkViolationCount(int $count): void
    {
        $this->budget->checkViolations($count);
    }

    /** @internal Count only an actual attempt to consult a configured record source. */
    public function beforeRecordLookup(): void
    {
        $this->budget->recordLookup();
    }

    /** @internal Charge a native comparison in a potentially quadratic rule. */
    public function beforePairwiseComparison(): void
    {
        $this->budget->comparePair();
    }

    /** @internal Bound potentially expensive exact decimal arithmetic. */
    public function beforeDivisibility(#[\SensitiveParameter] mixed $value, int|float|string $divisor): void
    {
        $this->budget->divisibility($value, $divisor);
    }

    /** @internal Validator passes the shared run budget to the walker. */
    public function traversalBudget(): TraversalBudgetInterface
    {
        return $this->budget;
    }

    public function resolve(string|FieldPath $path, ?FieldPath $relativeTo = null): FieldValue
    {
        return FieldResolver::resolveSnapshot($this->data, $path, $relativeTo);
    }

    public function __debugInfo(): array
    {
        return ['ruleName' => $this->ruleName, 'history' => $this->history];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Rule execution contexts cannot be serialized.');
    }

    public function __unserialize(array $data): void
    {
        throw new \LogicException('Rule execution contexts cannot be unserialized.');
    }
}
