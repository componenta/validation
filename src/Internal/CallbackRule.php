<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\RuleInterface;

/** @internal */
final class CallbackRule implements RuleInterface
{
    public string $name {
        get => 'callback';
    }

    /** @param Closure(FieldValue, RuleContext): (true|RuleFailure) $callback */
    public function __construct(private readonly Closure $callback) {}

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return ($this->callback)($field, $context);
    }
}
