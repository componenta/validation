<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Runs children in order until the first failure. */
final class Sequential implements RuleInterface
{
    /** @var non-empty-list<RuleInterface> */
    private readonly array $rules;

    public string $name {
        get => 'sequential(' . implode('|', array_map(
            static fn (RuleInterface $rule): string => $rule->name,
            $this->rules,
        )) . ')';
    }

    public function __construct(RuleInterface $rule, RuleInterface ...$rules)
    {
        $this->rules = [$rule, ...array_values($rules)];
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->validate(FieldValue::present(FieldPath::fromString(''), $value), new RuleContext()) === true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        foreach ($this->rules as $rule) {
            $result = $context->evaluate($rule, $field);
            if ($result !== true) {
                return $result;
            }
        }

        return true;
    }
}
