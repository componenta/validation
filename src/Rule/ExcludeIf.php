<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\RuleContext;

/** Skip the wrapped check when the referenced field is present and strictly equal. */
final class ExcludeIf implements RuleInterface
{
    public string $name {
        get => 'exclude_if(' . $this->rule->name . ')';
    }

    private readonly mixed $value;

    public function __construct(
        private readonly string $otherField,
        #[\SensitiveParameter] mixed $value,
        private readonly RuleInterface $rule,
    ) {
        PathSyntax::assertReference($otherField);
        $this->value = ValidationData::snapshotValue($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $other = $context->resolve($this->otherField, $field->path);
        return $other->present && $other->value === $this->value
            ? true
            : $context->evaluate($this->rule, $field);
    }
}
