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
 * RequiredIf rule: field is required if another field has a specific value.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RequiredIf implements RuleInterface
{
    public const string REQUIRED_IF_MESSAGE_ID = 'validation.required_if';

    public string $name {
        get => 'required_if';
    }

    private readonly mixed $expectedValue;

    /**
     * @param string $otherField Field to check in data
     * @param mixed $expectedValue Value that triggers required validation
     */
    public function __construct(
        private readonly string $otherField,
        #[\SensitiveParameter] mixed $expectedValue
    ) {
        PathSyntax::assertReference($otherField);
        $this->expectedValue = ValidationData::snapshotValue($expectedValue);
    }

    /**
     * Quick check: if condition is met, value must not be empty.
     *
     * @param mixed $value Value to check
     * @param mixed $otherValue The other field's value
     */
    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $otherValue = null): bool
    {
        ValidationData::assertAcyclic($otherValue);
        return $this->matchesSnapshot($value, $otherValue);
    }

    private function matchesSnapshot(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $otherValue): bool
    {
        // If condition not met, always valid
        if ($otherValue !== $this->expectedValue) {
            return true;
        }

        // Condition met - value must not be empty
        return ValuePresence::isFilled($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $path = $field->path;

        $other = $context->resolve($this->otherField, $field->path);

        if (!$other->present || $this->matchesSnapshot($value, $other->value)) {
            return true;
        }

        $violations = [];
        $violations[] = new Violation($path, self::REQUIRED_IF_MESSAGE_ID,
            [
                'field' => $this->otherField,
                'value' => is_scalar($this->expectedValue) ? (string) $this->expectedValue : gettype($this->expectedValue),
            ]
        );
        return new RuleFailure(...$violations);
    }

    /**
     * Provides default English message template.
     */
    public static function getMessages(): array
    {
        return [
            self::REQUIRED_IF_MESSAGE_ID => 'This field is required because ":field" equals ":value".',
        ];
    }
}
