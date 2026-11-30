<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Conditions;
use Componenta\Validation\RuleContext;

/** Selects a validation branch using a contextual boolean predicate. */
final class When implements RuleInterface
{
    /** @var \Closure(FieldValue, RuleContext): mixed */
    private readonly \Closure $callback;

    /**
     * @param callable(FieldValue, RuleContext): mixed $condition
     * @param RuleInterface $then Rule to apply when condition is true
     * @param RuleInterface|null $else Optional rule when the condition is false
     * @param string $name Non-empty name reported in the execution history
     */
    public function __construct(
        callable $condition,
        private readonly RuleInterface $then,
        private readonly ?RuleInterface $else = null,
        public readonly string $name = 'when',
    ) {
        if ($name === '') {
            throw new \InvalidArgumentException('A conditional rule requires a name.');
        }
        $this->callback = \Closure::fromCallable($condition);
    }

    /** Select a branch by comparing a referenced field to an explicitly typed value. */
    public static function forField(string $field, #[\SensitiveParameter] mixed $expected, RuleInterface $then, ?RuleInterface $else = null): self
    {
        return new self(Conditions::equals($field, $expected), $then, $else);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $condition = ($this->callback)($field, $context);
        if (!is_bool($condition)) {
            throw new \UnexpectedValueException('Validation condition must return bool.');
        }
        if ($condition) {
            return $context->evaluate($this->then, $field);
        }

        return $this->else === null ? true : $context->evaluate($this->else, $field);
    }
}
