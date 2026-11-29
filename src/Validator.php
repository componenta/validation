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
    ) {
        $this->rules = new Rules($rules);
        $this->formatter = $formatter ?? MessageFormatter::fromDefaults();
    }

    /** @param iterable<array-key, RuleInterface> $rules */
    public function withRules(iterable $rules): self
    {
        return new self($rules, $this->walker, $this->formatter, $this->locale, $this->clock);
    }

    public function withWalker(WalkerInterface $walker): self
    {
        return new self($this->rules, $walker, $this->formatter, $this->locale, $this->clock);
    }

    public function withFormatter(MessageFormatterInterface $formatter): self
    {
        return new self($this->rules, $this->walker, $formatter, $this->locale, $this->clock);
    }

    public function withLocale(string $locale): self
    {
        return new self($this->rules, $this->walker, $this->formatter, $locale, $this->clock);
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

        $context = $context === null
            ? new Context($default)
            : new Context(array_merge($default, $context->attributes));
        $errors = null;
        /** @var RuleCollectorInterface<RuleInterface>|iterable<array-key, RuleInterface> $rules */
        $rules = $context->getAttribute(ContextInterface::VALIDATION_RULES_ATTRIBUTE);

        if (!$rules instanceof Rules) {
            $rules = new Rules($rules);
            $context = $context->withAttribute(ContextInterface::VALIDATION_RULES_ATTRIBUTE, $rules);
        }

        if ($rules->count() === 0) {
            throw new LogicException('No validation rules provided.');
        }

        $skipMissing = (bool) $context->getAttribute(ContextInterface::SKIP_MISSING_RULES_ATTRIBUTE, false);
        $throwOnFailure = (bool) $context->getAttribute(ContextInterface::THROW_ON_FAILURE_ATTRIBUTE, false);
        $stopOnFirstFailure = (bool) $context->getAttribute(ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE, false);

        $formatter = $context->getAttribute(ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE);
        if (!$formatter instanceof MessageFormatterInterface) {
            throw new \InvalidArgumentException('Invalid message formatter.');
        }
        $locale = (string) $context->getAttribute(ContextInterface::LOCALE_ATTRIBUTE, $this->locale);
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
        );
        $targets = $this->walker instanceof Walker
            ? $this->walker->walkMaterialized($baseContext->data, $rules)
            : $this->walker->walk($baseContext->data, $rules);

        foreach ($targets as $target) {
            if ($target->rule === null) {
                if ($skipMissing) {
                    continue;
                }
                throw new LogicException("No rule defined for field '$target->path'");
            }

            $ruleName = $target->rule->name;
            $ruleContext = $baseContext->forRule($history, $ruleName);
            $result = $target->rule->validate($target->fieldValue, $ruleContext);
            $history = $history->withProcessed($target->path, $ruleName);

            if ($result === true) {
                continue;
            }
            $errors ??= new ErrorMessageCollector();
            foreach ($result->violations as $violation) {
                $errors->add((string) $violation->path, new ErrorMessage($violation, $locale, $formatter));
            }
            if ($stopOnFirstFailure) {
                break;
            }
        }

        if ($errors === null) {
            return true;
        }

        if ($throwOnFailure) {
            throw new ValidationException($errors);
        }

        return $errors;
    }
}
