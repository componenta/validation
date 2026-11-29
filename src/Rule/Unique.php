<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\RuleContext;

/** Checks a configured record source; does not interpret missing values as success. */
final class Unique implements RuleInterface
{
    public const string NOT_UNIQUE_MESSAGE_ID = 'validation.unique';

    public string $name {
        get => 'unique';
    }

    public function __construct(private readonly RecordLookupInterface $lookup) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && !$this->lookup->exists($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return $field->present && $this($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::NOT_UNIQUE_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::NOT_UNIQUE_MESSAGE_ID => 'The :attribute has already been taken.'];
    }
}
