<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Clock\Clock;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\MessageFormatterInterface;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use InvalidArgumentException;
use LogicException;
use Psr\Clock\ClockInterface;

final readonly class Validator implements ValidatorInterface
{
    /** @var RuleCollectorInterface<RuleInterface> */
    private RuleCollectorInterface $rules;

    private MessageFormatterInterface $formatter;

    /** @param iterable<array-key, RuleInterface> $rules */
    public function __construct(
        iterable $rules,
        private WalkerInterface $walker = new Walker(),
        ?MessageFormatterInterface $formatter = null,
        private string $locale = ConfigKey::LOCALE_EN,
        private ClockInterface $clock = new Clock(),
        private ValidationLimits $limits = new ValidationLimits(),
    ) {
        if ($locale === '') {
            throw new InvalidArgumentException('Validation locale must not be empty.');
        }
        $this->rules = new Rules($rules);
        $this->formatter = $formatter ?? MessageFormatter::fromDefaults();
    }

    /** @param iterable<array-key, RuleInterface> $rules */
    public function withRules(iterable $rules): self
    {
        return new self($rules, $this->walker, $this->formatter, $this->locale, $this->clock, $this->limits);
    }

    public function withWalker(WalkerInterface $walker): self
    {
        return new self($this->rules, $walker, $this->formatter, $this->locale, $this->clock, $this->limits);
    }

    public function withFormatter(MessageFormatterInterface $formatter): self
    {
        return new self($this->rules, $this->walker, $formatter, $this->locale, $this->clock, $this->limits);
    }

    public function withLocale(string $locale): self
    {
        return new self($this->rules, $this->walker, $this->formatter, $locale, $this->clock, $this->limits);
    }

    public function withLimits(ValidationLimits $limits): self
    {
        return new self($this->rules, $this->walker, $this->formatter, $this->locale, $this->clock, $limits);
    }

    public function validate(#[\SensitiveParameter] iterable $data, ?ValidationOptions $options = null): true|ErrorMessageCollectorInterface
    {
        $options ??= new ValidationOptions();
        $rules = $this->rules;
        if ($rules->count() === 0) {
            throw new LogicException('No validation rules provided.');
        }

        $messages = null;
        $history = new History();
        $baseContext = new RuleContext(
            $data,
            $history,
            $options->stopOnFirstFailure,
            attributes: $options->attributes,
            rules: $rules->toArray(),
            now: $this->clock->now(),
            limits: $this->limits,
        );
        $targets = $this->walker->walk($baseContext->data, $rules, $baseContext->traversalBudget());

        $violationCount = 0;
        foreach ($targets as $target) {
            if ($target->rule === null) {
                if ($options->skipUnknownFields) {
                    continue;
                }
                throw new LogicException("No rule defined for field '$target->path'");
            }

            $ruleName = $target->rule->name;
            $ruleContext = $baseContext->forRule($history, $ruleName);
            $result = $ruleContext->evaluate($target->rule, $target->fieldValue);
            $history = $history->withProcessed($target->path, $ruleName);

            if ($result === true) {
                continue;
            }
            $violationCount += count($result->items);
            $baseContext->budget->checkViolationCount($violationCount);
            $messages ??= [];
            foreach ($result->items as $violation) {
                $messages[$violation->path->value][] = new ErrorMessage($violation, $this->locale, $this->formatter);
            }
            if ($options->stopOnFirstFailure) {
                break;
            }
        }

        if ($messages === null) {
            return true;
        }

        // Group failures by concrete path before building the result. This
        // avoids repeated cloning and recounting of a growing child collector.
        $errors = new ErrorMessageCollector();
        foreach ($messages as $path => $group) {
            if (count($group) === 1) {
                $errors->add($path, $group[0]);
                continue;
            }
            $nested = new ErrorMessageCollector();
            foreach ($group as $index => $message) {
                $nested->add($index, $message);
            }
            $errors->add($path, $nested);
        }

        return $errors;
    }
}
