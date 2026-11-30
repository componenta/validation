<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\RelatedFields;
use Componenta\Validation\Internal\ValuePresence;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** Inclusive bounds on the number of filled fields, including the current field. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class FilledFields implements RuleInterface
{
    private readonly RelatedFields $fields;

    public string $name { get => 'filled_fields'; }

    /** @param string|array<array-key, mixed> $fields */
    public function __construct(
        string|array $fields,
        private readonly ?int $min = null,
        private readonly ?int $max = null,
    ) {
        if (($min === null && $max === null) || ($min !== null && $min < 0)
            || ($max !== null && $max < 0) || ($min !== null && $max !== null && $min > $max)) {
            throw new InvalidArgumentException('Filled-field bounds must be nonnegative and ordered.');
        }
        $this->fields = new RelatedFields($fields);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $count = $this->fields->countFilled($field, $context) + (int) ValuePresence::isFilled($field->value);
        if (($this->min === null || $count >= $this->min) && ($this->max === null || $count <= $this->max)) {
            return true;
        }

        $parameters = ['fields' => implode(', ', [$field->path->value, ...$this->fields->references])];
        $id = match (true) {
            $this->min === null => 'validation.filled_fields.max',
            $this->max === null => 'validation.filled_fields.min',
            default => 'validation.filled_fields.range',
        };
        if ($this->min !== null) {
            $parameters['min'] = $this->min;
        }
        if ($this->max !== null) {
            $parameters['max'] = $this->max;
        }
        $parameters['actual'] = $count;
        return new Violations(new Violation($field->path, $id, $parameters));
    }
}
