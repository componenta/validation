<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Number\Divisor;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Internal\DivisibilityWork;
use Componenta\Validation\RuleContext;

/** Exact decimal divisibility using Componenta Number, without an implicit float tolerance. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MultipleOf implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.multiple_of.invalid';

    public string $name {
        get => 'multiple_of';
    }

    private readonly Divisor $divisor;

    public function __construct(int|float|string $divisor)
    {
        // Validation supplies its own configurable cumulative work policy.
        // Do not impose a second, incompatible fixed per-operand ceiling.
        $this->divisor = new Divisor($divisor, maxInputLength: null);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        DivisibilityWork::charge(new ValidationBudget(), $value, $this->divisor->divisor);
        return $this->divisor->matches($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        DivisibilityWork::charge($context->budget, $field->value, $this->divisor->divisor);
        return $this->divisor->matches($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must be a multiple of the configured divisor.'];
    }
}
