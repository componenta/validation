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
 * NotEquals rule: value must not equal another field's value.
 *
 * Uses strict comparison (===) by default.
 *
 * Example:
 *   new NotEquals('old_password') // new password must differ from old
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NotEquals implements RuleInterface
{
    public const string EQUAL_MESSAGE_ID = 'validation.not_equals.equal';

    public string $name {
        get => 'not_equals';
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
     * Quick check if two values are not equal.
     */
    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $other = null): bool
    {
        return !ValueEquality::matches($value, $other, $this->strict);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $other = $context->resolve($this->otherField, $field->path);

        if ($other->present && $field->present && !ValueEquality::matchesSnapshot($value, $other->value, $this->strict)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::EQUAL_MESSAGE_ID, [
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
            self::EQUAL_MESSAGE_ID => 'The value must be different from :other.',
        ];
    }
}
