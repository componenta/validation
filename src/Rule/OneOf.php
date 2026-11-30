<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Passes when any child succeeds, even in stop-on-first-failure mode. */
final class OneOf implements RuleInterface
{
    /** @var non-empty-list<RuleInterface> */
    private readonly array $rules;

    public string $name {
        get => 'one_of(' . implode('|', array_map(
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
        $stopFirst = $context->stopOnFirstFailure;
        $firstErrors = null;
        $errors = null;

        foreach ($this->rules as $rule) {
            $result = $context->evaluate($rule, $field);
            if ($result === true) {
                return true;
            }

            $firstErrors ??= $result;
            if (!$stopFirst) {
                $errors ??= [];
                $context->budget->checkViolationCount(count($errors) + count($result->items));
                array_push($errors, ...$result->items);
            }
        }

        // At least one child is required and every child failed here.
        return $stopFirst
            ? $firstErrors ?? throw new \LogicException('Missing alternative failure.')
            : new Violations(...($errors ?? throw new \LogicException('Missing alternative failures.')));
    }
}
