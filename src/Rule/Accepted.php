<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Accepted rule: value must be accepted.
 *
 * Accepted values:
 * - true
 * - 1
 * - "1"
 * - "true"
 * - "on"
 * - "yes"
 *
 * Example:
 *   #[Accepted]
 *   public bool $terms;
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Accepted implements RuleInterface
{
    public const string NOT_ACCEPTED_MESSAGE_ID = 'validation.accepted.not_accepted';

    public string $name {
        get => 'accepted';
    }

    public function __construct() {}

    /**
     * Quick check.
     */
    public function __invoke(mixed $value): bool
    {
        return $this->isAccepted($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this->isAccepted($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;

        $violations[] = new Violation($path, self::NOT_ACCEPTED_MESSAGE_ID);

        return new Violations(...$violations);
    }

    private function isAccepted(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value === true;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return in_array(
                strtolower($value),
                ['1', 'true', 'on', 'yes'],
                true
            );
        }

        return false;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ACCEPTED_MESSAGE_ID => 'The value must be accepted.',
        ];
    }
}