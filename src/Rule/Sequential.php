<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Unless ExcludeIf bypasses the group, runs constraints in order until the first failure. */
final class Sequential implements RuleInterface
{
    /** @var non-empty-list<RuleInterface> */
    private array $rules;

    public string $name {
        get => 'sequential(' . implode('|', array_map(
            static fn (RuleInterface $rule): string => $rule->name,
            $this->rules,
        )) . ')';
    }

    public function __construct(RuleInterface $rule, RuleInterface ...$rules)
    {
        $this->rules = [$rule, ...$rules];
    }

    public function __invoke(mixed $value): bool
    {
        return $this->validate(FieldValue::present(FieldPath::fromString(''), $value), new RuleContext()) === true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        foreach ($this->rules as $rule) {
            if ($rule instanceof ExcludeIf && $rule->shouldExclude($field, $context)) {
                return true;
            }
        }

        foreach ($this->rules as $rule) {
            if ($rule instanceof ExcludeIf) {
                continue;
            }

            $result = $rule->validate($field, $context);
            if ($result !== true) {
                return $result;
            }
        }

        return true;
    }
}
