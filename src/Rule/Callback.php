<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Adapts a trusted application callable to a contextual validation rule. */
final class Callback implements RuleInterface
{
    private readonly Closure $callback;

    public string $name {
        get => 'callback';
    }

    /** @param callable(FieldValue, RuleContext): (true|Violations) $callback */
    public function __construct(callable $callback)
    {
        $this->callback = Closure::fromCallable($callback);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return ($this->callback)($field, $context);
    }
}
