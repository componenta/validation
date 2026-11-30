<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Validates every child, retaining failures in declaration order. */
final class AllOf implements RuleInterface
{
    /** @var list<RuleInterface> */
    private readonly array $rules;

    public string $name {
        get => 'all_of(' . implode('|', array_map(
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
        $errors = null;
        $stopFirst = $context->stopOnFirstFailure;

        foreach ($this->rules as $rule) {
            $result = $context->evaluate($rule, $field);
            if ($result === true) {
                continue;
            }

            $errors ??= [];
            $context->budget->checkViolationCount(count($errors) + count($result->items));
            array_push($errors, ...$result->items);

            if ($stopFirst) {
                break;
            }
        }

        return $errors === null ? true : new Violations(...$errors);
    }
}
