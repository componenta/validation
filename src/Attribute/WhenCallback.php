<?php

declare(strict_types=1);

namespace Componenta\Validation\Attribute;

use Attribute;
use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Internal\CallbackRule;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\When;

/** Selects a validation branch using the current value and context. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final class WhenCallback extends RuleAttribute
{
    /**
     * @param Closure(FieldValue, RuleContext): bool $condition
     * @param string|(Closure(FieldValue, RuleContext): (true|RuleFailure)) $then
     * @param string|(Closure(FieldValue, RuleContext): (true|RuleFailure)) $else
     */
    public function __construct(
        private readonly Closure $condition,
        private readonly string|Closure $then,
        private readonly string|Closure $else = '',
    ) {
        parent::__construct('when');
    }

    #[\Override]
    public function buildRule(RuleFactoryInterface $factory): RuleInterface
    {
        return new When(
            $this->condition,
            self::buildBranch($factory, $this->then),
            $this->else === '' ? new Nullable() : self::buildBranch($factory, $this->else),
        );
    }

    /** @param string|(Closure(FieldValue, RuleContext): (true|RuleFailure)) $branch */
    private static function buildBranch(RuleFactoryInterface $factory, string|Closure $branch): RuleInterface
    {
        return $branch instanceof Closure ? new CallbackRule($branch) : $factory->createRule($branch);
    }
}
