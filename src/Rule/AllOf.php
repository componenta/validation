<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\RuleContext;

/** Validates every constraint unless Nullable or ExcludeIf bypasses the group. */
final class AllOf implements RuleInterface
{
    /** @var list<RuleInterface> */
    private array $rules = [];

    private bool $nullable = false;

    public string $name {
        get {
            $names = array_map(
                static fn (RuleInterface $rule): string => $rule->name,
                $this->rules,
            );

            if ($this->nullable) {
                array_unshift($names, 'nullable');
            }

            return 'all_of(' . implode('|', $names) . ')';
        }
    }

    public function __construct(RuleInterface $rule, RuleInterface ...$rules)
    {
        foreach ([$rule, ...$rules] as $candidate) {
            if ($candidate instanceof Nullable) {
                $this->nullable = true;
                continue;
            }

            if ($candidate instanceof self) {
                $this->nullable = $this->nullable || $candidate->nullable;
                array_push($this->rules, ...$candidate->rules);
                continue;
            }

            $this->rules[] = $candidate;
        }
    }

    public function __invoke(mixed $value): bool
    {
        return $this->validate(FieldValue::present(FieldPath::fromString(''), $value), new RuleContext()) === true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        if ($field->value === null && $this->nullable) {
            return true;
        }

        foreach ($this->rules as $rule) {
            if ($rule instanceof ExcludeIf && $rule->shouldExclude($field, $context)) {
                return true;
            }
        }

        $errors = null;
        $stopFirst = $context->stopOnFirstFailure;

        foreach ($this->rules as $rule) {
            if ($rule instanceof ExcludeIf) {
                continue;
            }

            $result = $rule->validate($field, $context);
            if ($result === true) {
                continue;
            }

            $errors ??= [];
            array_push($errors, ...$result->violations);

            if ($stopFirst) {
                break;
            }
        }

        return $errors === null ? true : new RuleFailure(...$errors);
    }
}
