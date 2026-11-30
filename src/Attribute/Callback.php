<?php

declare(strict_types=1);

namespace Componenta\Validation\Attribute;

use Attribute;
use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\Callback as CallbackRule;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Rule\RuleInterface;

/** Validates a field through a callback. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final class Callback extends RuleAttribute
{
    /** @param Closure(FieldValue, RuleContext): (true|RuleFailure) $callback */
    public function __construct(private readonly Closure $callback)
    {
        parent::__construct('callback');
    }

    #[\Override]
    public function buildRule(RuleFactoryInterface $factory): RuleInterface
    {
        return new CallbackRule($this->callback);
    }
}
