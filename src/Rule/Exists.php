<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\WorkType;

/** Checks a configured record source; does not interpret missing values as success. */
final class Exists implements RuleInterface
{
    public const string NOT_EXISTS_MESSAGE_ID = 'validation.exists';

    public string $name {
        get => 'exists';
    }

    public function __construct(private readonly RecordLookupInterface $lookup) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && $this->lookup->exists($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        if ($field->present && (is_int($field->value) || is_string($field->value))) {
            $context->budget->consume(WorkType::RecordLookup);
            if ($this($field->value)) {
                return true;
            }
        }
        return new Violations(new Violation($field->path, self::NOT_EXISTS_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::NOT_EXISTS_MESSAGE_ID => 'The selected :attribute does not exist.'];
    }
}
