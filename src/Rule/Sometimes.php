<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Skip the wrapped check only when the field is absent. */
final class Sometimes implements RuleInterface
{
    public string $name {
        get => 'sometimes(' . $this->rule->name . ')';
    }

    public function __construct(private readonly RuleInterface $rule) {}

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return !$field->present ? true : $context->evaluate($this->rule, $field);
    }
}
