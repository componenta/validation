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
final class RequiredWithAll implements RuleInterface
{
    public const string REQUIRED_WITH_ALL_MESSAGE_ID = 'validation.required_with_all';
    private readonly RelatedFields $fields;

    public string $name { get => 'required_with_all'; }

    public function __construct(string|array $fields)
    {
        $this->fields = new RelatedFields($fields);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value, bool $allFilled = false): bool
    {
        return !$allFilled || ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $filled = $this->fields->filled($field, $context);
        $required = count($filled) === count($this->fields->references);
        return !$required || ValuePresence::isFilled($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::REQUIRED_WITH_ALL_MESSAGE_ID, [
                'fields' => implode(', ', $this->fields->references),
            ]));
    }

    public static function getMessages(): array
    {
        return [self::REQUIRED_WITH_ALL_MESSAGE_ID => 'This field is required when all of :fields are filled.'];
    }
}
