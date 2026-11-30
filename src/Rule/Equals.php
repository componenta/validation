<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\Internal\ValueEquality;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Equals rule: value must equal another field's value.
 *
 * Uses strict comparison (===) by default.
 *
 * Example:
 *   new Equals('password') // for password_confirmation field
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Equals implements RuleInterface
{
    public const string NOT_EQUAL_MESSAGE_ID = 'validation.equals.not_equal';

    public string $name {
        get => 'equals';
    }

    /**
     * @param string $otherField Field to compare with
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        private readonly string $otherField,
        private readonly bool $strict = true,
    ) {
        PathSyntax::assertReference($otherField);
    }

    /**
     * Quick check if two values are equal.
     */
    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $other = null): bool
    {
        return ValueEquality::matches($value, $other, $this->strict);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $other = $context->resolve($this->otherField, $field->path);

        if ($other->present && $field->present && ValueEquality::matchesSnapshot($value, $other->value, $this->strict)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_EQUAL_MESSAGE_ID, [
            'other' => $this->otherField,
        ]);

        return new Violations(...$violations);
    }

    /**
     * Get value from nested array using dot notation.
     */
    public static function getMessages(): array
    {
        return [
            self::NOT_EQUAL_MESSAGE_ID => 'The value must match :other.',
        ];
    }
}
