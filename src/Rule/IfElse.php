<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/**
 * IfElse: conditional validation with two branches.
 *
 * If condition returns true, apply ifTrue rule.
 * Otherwise, apply ifFalse rule.
 *
 * Example:
 *   new IfElse(
 *       fn($value, $context) => $value['type'] === 'email',
 *       new Email(),
 *       new Phone()
 *   )
 */
final class IfElse implements RuleInterface
{
    public readonly string $name;

    /**
     * @var callable
     */
    private readonly \Closure $callback;

    /**
     * @param callable(FieldValue, RuleContext): bool $callback Condition callback
     * @param RuleInterface $ifTrue Rule to apply if condition is true
     * @param RuleInterface $ifFalse Rule to apply if condition is false
     * @param string|null $name Optional custom name
     */
    public function __construct(
        callable $callback,
        private readonly RuleInterface $ifTrue,
        private readonly RuleInterface $ifFalse,
        ?string $name = null
    ) {
        $this->callback = \Closure::fromCallable($callback);
        $this->name = $name ?? sprintf(
            'if_else(%s,%s)',
            $this->ifTrue->name,
            $this->ifFalse->name
        );
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $condition = ($this->callback)($field, $context);
        if (!is_bool($condition)) {
            throw new \UnexpectedValueException('Validation condition must return bool.');
        }
        if ($condition) {
            return $context->evaluate($this->ifTrue, $field);
        }

        return $context->evaluate($this->ifFalse, $field);
    }
}
