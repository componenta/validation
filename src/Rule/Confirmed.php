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
 * Confirms that the field value matches another field (usually *_confirmation).
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Confirmed implements RuleInterface
{
    public const string NOT_MATCH_MESSAGE_ID = 'validation.confirmed.not_match';

    public function __construct(
        private readonly string $confirmationField = 'confirmation'
    ) {
        PathSyntax::assertReference($confirmationField);
    }

    public string $name {
        get => 'confirmed';
    }

    /**
     * Quick check if two values match.
     */
    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $confirmation = null): bool
    {
        return ValueEquality::matches($value, $confirmation, true);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $path = $field->path;

        $other = $context->resolve($this->confirmationField, $field->path);

        if ($other->present && $field->present && ValueEquality::matchesSnapshot($value, $other->value, true)) {
            return true;
        }

        $violations = [];
        $violations[] = new Violation($path, self::NOT_MATCH_MESSAGE_ID, [
            'confirmation' => $this->confirmationField,
        ]);
        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_MATCH_MESSAGE_ID => 'The value does not match :confirmation.',
        ];
    }
}
