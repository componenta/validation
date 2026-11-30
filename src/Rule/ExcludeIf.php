<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Conditions;
use Componenta\Validation\RuleContext;

/** Skip the wrapped check when the referenced field is present and strictly equal. */
final class ExcludeIf implements RuleInterface
{
    public string $name {
        get => 'exclude_if(' . $this->rule->name . ')';
    }

    private readonly When $when;

    public function __construct(
        string $otherField,
        #[\SensitiveParameter] mixed $value,
        private readonly RuleInterface $rule,
    ) {
        $this->when = new When(Conditions::not(Conditions::equals($otherField, $value)), $rule);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this->when->validate($field, $context);
    }
}
