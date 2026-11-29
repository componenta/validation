<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/**
 * ExcludeIf rule: skip validation entirely if another field has a specific value.
 *
 * Unlike ProhibitedIf (which requires field to be empty), this rule
 * simply skips all validation when the condition is met.
 *
 * Example:
 *   new ExcludeIf('is_draft', true) // skip validation when is_draft is true
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ExcludeIf implements RuleInterface
{
    public string $name {
        get => 'exclude_if';
    }

    /**
     * @param string $otherField Field to check
     * @param mixed $value Value that triggers exclusion
     */
    public function __construct(
        private readonly string $otherField,
        private readonly mixed $value,
    ) {}

    /**
     * Always returns true - ExcludeIf is a meta-rule that affects validation flow.
     */
    public function __invoke(mixed $value): bool
    {
        return true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return true;
    }

    public function shouldExclude(FieldValue $field, RuleContext $context): bool
    {
        $other = $context->resolve($this->otherField, $field->path);

        return $other->present && $other->value === $this->value;
    }

    public static function getMessages(): array
    {
        return [];
    }
}
