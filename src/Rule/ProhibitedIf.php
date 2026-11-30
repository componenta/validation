<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\ValuePresence;
use Componenta\Validation\Error\Violation;

/**
 * ProhibitedIf rule: field must be empty/missing if another field has a specific value.
 *
 * Example:
 *   new ProhibitedIf('type', 'guest') // prohibited when type is 'guest'
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ProhibitedIf implements RuleInterface
{
    public const string PROHIBITED_MESSAGE_ID = 'validation.prohibited_if';

    public string $name {
        get => 'prohibited_if';
    }

    private readonly mixed $value;

    /**
     * @param string $otherField Field to check
     * @param mixed $value Value that triggers prohibition
     */
    public function __construct(
        private readonly string $otherField,
        #[\SensitiveParameter] mixed $value,
    ) {
        PathSyntax::assertReference($otherField);
        $this->value = ValidationData::snapshotValue($value);
    }

    /**
     * Quick check: if condition is met, value must be empty.
     *
     * @param mixed $value Value to check
     * @param mixed $otherValue The other field's value
     */
    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $otherValue = null): bool
    {
        ValidationData::assertAcyclic($otherValue);
        // If condition not met, field is allowed
        if ($otherValue !== $this->value) {
            return true;
        }

        // Condition met - field must be empty
        return !ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $other = $context->resolve($this->otherField, $field->path);

        // If condition not met, field is allowed
        if (!$other->present || $other->value !== $this->value) {
            return true;
        }

        // Condition met - field must be empty
        $isEmpty = !ValuePresence::isFilled($value);

        if ($isEmpty) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::PROHIBITED_MESSAGE_ID, [
            'field' => $this->otherField,
            'value' => is_scalar($this->value) ? (string) $this->value : gettype($this->value),
        ]);

        return new RuleFailure(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::PROHIBITED_MESSAGE_ID => 'This field is prohibited when :field is :value.',
        ];
    }
}
