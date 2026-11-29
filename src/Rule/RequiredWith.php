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
final class RequiredWith implements RuleInterface
{
    public const string REQUIRED_WITH_MESSAGE_ID = 'validation.required_with';
    private readonly RelatedFields $fields;

    public string $name { get => 'required_with'; }

    public function __construct(string|array $fields)
    {
        $this->fields = new RelatedFields($fields);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value, bool $otherPresent = false): bool
    {
        return !$otherPresent || ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $filled = $this->fields->filled($field, $context);
        $required = $filled !== [];
        return !$required || ValuePresence::isFilled($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::REQUIRED_WITH_MESSAGE_ID, [
                'fields' => implode(', ', $filled),
            ]));
    }

    public static function getMessages(): array
    {
        return [self::REQUIRED_WITH_MESSAGE_ID => 'This field is required when any of :fields is filled.'];
    }
}
