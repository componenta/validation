<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Clock\Clock;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Exception\ValidationException;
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

    public function validate(#[\SensitiveParameter] iterable $data, ?ContextInterface $context = null): true|ErrorMessageCollectorInterface
    {
        $default = [
            ContextInterface::VALIDATION_RULES_ATTRIBUTE => $this->rules,
            ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE => false,
            ContextInterface::SKIP_MISSING_RULES_ATTRIBUTE => true,
            ContextInterface::THROW_ON_FAILURE_ATTRIBUTE => false,
            ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE => $this->formatter,
            ContextInterface::LOCALE_ATTRIBUTE => $this->locale,
        ];

        $options = array_replace($default, $context?->attributes ?? []);
        foreach ([
            ContextInterface::SKIP_MISSING_RULES_ATTRIBUTE,
            ContextInterface::THROW_ON_FAILURE_ATTRIBUTE,
            ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE,
        ] as $key) {
            if (!is_bool($options[$key])) {
                throw new InvalidArgumentException('Validation option ' . $key . ' must be a boolean.');
            }
        }
        $formatter = $options[ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE];
        if (!$formatter instanceof MessageFormatterInterface) {
            throw new InvalidArgumentException('Invalid message formatter.');
        }
        $locale = $options[ContextInterface::LOCALE_ATTRIBUTE];
        if (!is_string($locale) || $locale === '') {
            throw new InvalidArgumentException('Validation locale must be a non-empty string.');
        }
        $rules = $options[ContextInterface::VALIDATION_RULES_ATTRIBUTE];
        if (!is_iterable($rules)) {
            throw new InvalidArgumentException('Validation rules must be iterable.');
        }
        $rules = $rules instanceof Rules ? $rules : new Rules($rules);
        if ($rules->count() === 0) {
            throw new LogicException('No validation rules provided.');
        }

        $messages = null;
        $skipMissing = $options[ContextInterface::SKIP_MISSING_RULES_ATTRIBUTE];
        $throwOnFailure = $options[ContextInterface::THROW_ON_FAILURE_ATTRIBUTE];
        $stopOnFirstFailure = $options[ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE];
        $context = new Context($options);
        $history = $context->history;
        $attributes = array_diff_key($context->attributes, array_fill_keys([
            ContextInterface::VALIDATION_RULES_ATTRIBUTE,
            ContextInterface::VALIDATION_DATA_ATTRIBUTE,
            ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE,
            ContextInterface::SKIP_MISSING_RULES_ATTRIBUTE,
            ContextInterface::THROW_ON_FAILURE_ATTRIBUTE,
            ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE,
            ContextInterface::LOCALE_ATTRIBUTE,
            ContextInterface::CURRENT_PATH_ATTRIBUTE,
            ContextInterface::CURRENT_FIELD_ATTRIBUTE,
            ContextInterface::CURRENT_RULE_ATTRIBUTE,
            ContextInterface::PROCESSED_RULES_ATTRIBUTE,
            ContextInterface::PROCESSED_FIELDS_ATTRIBUTE,
            ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE,
            ContextInterface::LAST_PROCESSED_FIELD_ATTRIBUTE,
        ], true));
        $baseContext = new RuleContext(
            $data,
            $history,
            $stopOnFirstFailure,
            attributes: $attributes,
            rules: $rules->toArray(),
            now: $this->clock->now(),
            limits: $this->limits,
        );
        $targets = $this->walker instanceof Walker
            ? $this->walker->walkMaterialized($baseContext->data, $rules, $baseContext->visitTarget(...))
            : $this->walker->walk($baseContext->data, $rules);

        $violationCount = 0;
        foreach ($targets as $target) {
            if (!$this->walker instanceof Walker) {
                $baseContext->visitTarget($target->path);
            }
            if ($target->rule === null) {
                if ($skipMissing) {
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
            $violationCount += count($result->violations);
            $baseContext->checkViolationCount($violationCount);
            $messages ??= [];
            foreach ($result->violations as $violation) {
                $messages[$violation->path->value][] = new ErrorMessage($violation, $locale, $formatter);
            }
            if ($stopOnFirstFailure) {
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

        if ($throwOnFailure) {
            throw new ValidationException($errors);
        }

        return $errors;
    }
}
