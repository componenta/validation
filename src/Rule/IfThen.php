<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/**
 * Conditional rule: applies the inner rule only if a given condition is true.
 */
final class IfThen implements RuleInterface
{
    public readonly string $name;

    /**
     * @var callable
     */
    private readonly \Closure $callback;

    /**
     * @param callable(FieldValue, RuleContext): bool $callback A callback returning true if rule should be applied
     * @param RuleInterface $rule Inner rule to apply
     * @param string|null $name Optional custom name, defaults to inner rule's name
     */
    public function __construct(
        callable $callback,
        private readonly RuleInterface $rule,
        ?string $name = null
    ) {
        $this->callback = \Closure::fromCallable($callback);
        $this->name = $name ?? $rule->name;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $condition = ($this->callback)($field, $context);
        if (!is_bool($condition)) {
            throw new \UnexpectedValueException('Validation condition must return bool.');
        }
        if ($condition) {
            return $context->evaluate($this->rule, $field);
        }

        return true;
    }
}
