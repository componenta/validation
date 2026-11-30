<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Clock\Clock;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use LogicException;
use Psr\Clock\ClockInterface;

final readonly class Validator implements ValidatorInterface
{
    /** @var RuleCollectorInterface<RuleInterface> */
    private RuleCollectorInterface $rules;

    /** @param iterable<array-key, RuleInterface> $rules */
    public function __construct(
        iterable $rules,
        private WalkerInterface $walker = new Walker(),
        private ClockInterface $clock = new Clock(),
        private ValidationLimits $limits = new ValidationLimits(),
    ) {
        $this->rules = $rules instanceof Rules ? $rules : new Rules($rules);
    }

    /** @param iterable<array-key, RuleInterface> $rules */
    public function withRules(iterable $rules): self
    {
        return new self($rules, $this->walker, $this->clock, $this->limits);
    }

    public function withWalker(WalkerInterface $walker): self
    {
        return new self($this->rules, $walker, $this->clock, $this->limits);
    }

    public function withLimits(ValidationLimits $limits): self
    {
        return new self($this->rules, $this->walker, $this->clock, $limits);
    }

    public function validate(#[\SensitiveParameter] iterable $data, #[\SensitiveParameter] ?ValidationOptions $options = null): true|Violations
    {
        $options ??= new ValidationOptions();
        $rules = $this->rules;
        if ($rules->count() === 0) {
            throw new LogicException('No validation rules provided.');
        }

        $violations = [];
        $baseContext = new RuleContext(
            $data,
            $options->stopOnFirstFailure,
            attributes: $options->attributes,
            now: $this->clock->now(),
            limits: $this->limits,
        );
        $history = $baseContext->history;
        $targets = $this->walker->walk($baseContext->data, $rules, $baseContext->traversalBudget());

        foreach ($targets as $target) {
            if ($target->rule === null) {
                if ($options->skipUnknownFields) {
                    continue;
                }
                $safePath = addcslashes($target->path, "\0..\37\177..\377\\'");
                throw new LogicException("No rule defined for field '$safePath'");
            }

            $ruleName = $target->rule->name;
            $ruleContext = $baseContext->forHistory($history);
            $result = $ruleContext->evaluate($target->rule, $target->fieldValue);
            $history = $history->withProcessed($target->fieldValue->path, $ruleName);

            if ($result === true) {
                continue;
            }
            $baseContext->budget->checkViolationCount(count($violations) + count($result));
            array_push($violations, ...$result->items);
            if ($options->stopOnFirstFailure) {
                break;
            }
        }

        return $violations === [] ? true : new Violations(...$violations);
    }
}
