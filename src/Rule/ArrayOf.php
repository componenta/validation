<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldPath;

/** Applies one rule to every array item. */
final class ArrayOf implements RuleInterface
{
    public const string NOT_ARRAY_MESSAGE_ID = 'validation.array_of.not_array';

    public string $name {
        get => 'array_of(' . $this->rule->name . ')';
    }

    public function __construct(private readonly RuleInterface $rule) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->validate(FieldValue::present(FieldPath::fromString(''), $value), new RuleContext()) === true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if (!is_array($value)) {
            return new Violations(new Violation($field->path, self::NOT_ARRAY_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));
        }

        $violations = null;
        foreach ($value as $index => $item) {
            $result = $context->evaluate($this->rule, FieldValue::fromSnapshot($field->path->child($index), $item));
            if ($result === true) {
                continue;
            }

            $violations ??= [];
            $context->budget->checkViolationCount(count($violations) + count($result->items));
            array_push($violations, ...$result->items);
            if ($context->stopOnFirstFailure) {
                break;
            }
        }

        return $violations === null ? true : new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ARRAY_MESSAGE_ID => 'The value must be an array.',
        ];
    }
}
