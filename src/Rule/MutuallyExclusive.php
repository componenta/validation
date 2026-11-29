<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\RelatedFields;
use Componenta\Validation\Internal\ValuePresence;

/** Counts filled fields, including the validated field. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MutuallyExclusive implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.mutually_exclusive';
    private readonly RelatedFields $fields;

    public string $name { get => 'mutually_exclusive'; }

    public function __construct(string|array $fields)
    {
        $this->fields = new RelatedFields($fields);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $count = count($this->fields->filled($field, $context)) + (int) ValuePresence::isFilled($field->value);
        return $count <= 1
            ? true
            : new RuleFailure(new Violation($field->path, self::MESSAGE_ID, [
                'fields' => implode(', ', [$field->path->value, ...$this->fields->references]),
            ]));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'At most one of :fields may be filled.'];
    }
}
