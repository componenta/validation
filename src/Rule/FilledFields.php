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

    public function __construct(
        string|array $fields,
        private readonly ?int $min = null,
        private readonly ?int $max = null,
        public readonly string $name = 'filled_fields',
    ) {
        if (($min === null && $max === null) || ($min !== null && $min < 0)
            || ($max !== null && $max < 0) || ($min !== null && $max !== null && $min > $max)) {
            throw new InvalidArgumentException('Filled-field bounds must be nonnegative and ordered.');
        }
        if ($name === '') {
            throw new InvalidArgumentException('A filled-fields rule requires a name.');
        }
        $this->fields = new RelatedFields($fields);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $count = count($this->fields->filled($field, $context)) + (int) ValuePresence::isFilled($field->value);
        if (($this->min === null || $count >= $this->min) && ($this->max === null || $count <= $this->max)) {
            return true;
        }

        $parameters = ['fields' => implode(', ', [$field->path->value, ...$this->fields->references])];
        // Preserve the established diagnostics for the three common constraints.
        $id = match (true) {
            $this->min === 1 && $this->max === 1 => 'validation.exactly_one',
            $this->min === 1 && $this->max === null => 'validation.at_least_one',
            $this->min === null && $this->max === 1 => 'validation.mutually_exclusive',
            $this->min === null => 'validation.filled_fields.max',
            $this->max === null => 'validation.filled_fields.min',
            default => 'validation.filled_fields.range',
        };
        if (str_starts_with($id, 'validation.filled_fields.')) {
            if ($this->min !== null) {
                $parameters['min'] = $this->min;
            }
            if ($this->max !== null) {
                $parameters['max'] = $this->max;
            }
            $parameters['actual'] = $count;
        }
        return new Violations(new Violation($field->path, $id, $parameters));
    }

    public static function getMessages(): array
    {
        return [
            'validation.exactly_one' => 'Exactly one of :fields must be filled.',
            'validation.at_least_one' => 'At least one of :fields must be filled.',
            'validation.mutually_exclusive' => 'At most one of :fields may be filled.',
            'validation.filled_fields.min' => 'At least :min of :fields must be filled; :actual are filled.',
            'validation.filled_fields.max' => 'At most :max of :fields may be filled; :actual are filled.',
            'validation.filled_fields.range' => 'Between :min and :max of :fields must be filled; :actual are filled.',
        ];
    }
}
