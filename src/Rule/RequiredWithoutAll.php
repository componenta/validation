<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\RelatedFields;
use Componenta\Validation\Internal\ValuePresence;

/** Require a filled value when the specified related-field condition holds. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RequiredWithoutAll implements RuleInterface
{
    public const string REQUIRED_WITHOUT_ALL_MESSAGE_ID = 'validation.required_without_all';
    private readonly RelatedFields $fields;

    public string $name { get => 'required_without_all'; }

    public function __construct(string|array $fields)
    {
        $this->fields = new RelatedFields($fields);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value, bool $allEmpty = false): bool
    {
        return !$allEmpty || ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $filled = $this->fields->filled($field, $context);
        $required = $filled === [];
        return !$required || ValuePresence::isFilled($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::REQUIRED_WITHOUT_ALL_MESSAGE_ID, [
                'fields' => implode(', ', $this->fields->references),
            ]));
    }

    public static function getMessages(): array
    {
        return [self::REQUIRED_WITHOUT_ALL_MESSAGE_ID => 'This field is required when all of :fields are empty.'];
    }
}
