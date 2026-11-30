<?php

declare(strict_types=1);

namespace Componenta\Validation\Attribute;

use Attribute;
use Closure;
use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\When as WhenRule;
use Componenta\Validation\RuleContext;

/** Selects a rule declaration by strict equality with a referenced field. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final class When extends RuleAttribute
{
    /** @var Closure(FieldValue, RuleContext): bool */
    private readonly Closure $condition;

    public function __construct(
        string $field,
        #[\SensitiveParameter] mixed $expected,
        public readonly string $then,
        public readonly ?string $else = null,
    ) {
        parent::__construct('when');
        $this->condition = Conditions::equals($field, $expected);
    }

    #[\Override]
    public function buildRule(RuleFactoryInterface $factory): RuleInterface
    {
        $thenRule = $factory->createRule($this->then);
        $elseRule = $this->else === null ? null : $factory->createRule($this->else);

        return new WhenRule($this->condition, $thenRule, $elseRule);
    }
}
