<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Passes when ExcludeIf bypasses the group or at least one constraint passes. */
final class OneOf implements RuleInterface
{
    /** @var non-empty-list<RuleInterface> */
    private array $rules;

    public string $name {
        get => 'one_of(' . implode('|', array_map(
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

        $stopFirst = $context->stopOnFirstFailure;
        $firstErrors = null;
        $errors = null;
        $hasConstraint = false;

        foreach ($this->rules as $rule) {
            if ($rule instanceof ExcludeIf) {
                continue;
            }

            if ($rule instanceof Nullable) {
                if ($rule($field->value)) {
                    return true;
                }

                continue;
            }

            $hasConstraint = true;
            $result = $rule->validate($field, $context);
            if ($result === true) {
                return true;
            }

            $firstErrors ??= $result;
            if (!$stopFirst) {
                $errors ??= [];
                array_push($errors, ...$result->violations);
            }
        }

        if (!$hasConstraint) {
            return true;
        }

        return $stopFirst
            ? $firstErrors ?? new RuleFailure()
            : new RuleFailure(...($errors ?? []));
    }
}
