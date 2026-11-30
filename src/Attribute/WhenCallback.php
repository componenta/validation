<?php

declare(strict_types=1);

namespace Componenta\Validation\Attribute;

use Attribute;
use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\When;

/** Selects a validation branch using the current value and context. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final class WhenCallback extends RuleAttribute
{
    /**
     * @param Closure(FieldValue, RuleContext): bool $condition
     * @param string|(Closure(FieldValue, RuleContext): (true|Violations)) $then
     * @param string|(Closure(FieldValue, RuleContext): (true|Violations))|null $else
     */
    public function __construct(
        private readonly Closure $condition,
        private readonly string|Closure $then,
        private readonly string|Closure|null $else = null,
    ) {
        parent::__construct('when');
    }

    #[\Override]
    public function buildRule(RuleFactoryInterface $factory): RuleInterface
    {
        return new When(
            $this->condition,
            self::buildBranch($factory, $this->then),
            $this->else === null ? null : self::buildBranch($factory, $this->else),
        );
    }

    /** @param string|(Closure(FieldValue, RuleContext): (true|Violations)) $branch */
    private static function buildBranch(RuleFactoryInterface $factory, string|Closure $branch): RuleInterface
    {
        return $branch instanceof Closure ? new Callback($branch) : $factory->createRule($branch);
    }
}
