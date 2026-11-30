<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * In rule: value must be one of the allowed values.
 *
 * Uses strict comparison by default.
 *
 * Example:
 *   new In(['draft', 'published', 'archived'])
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class In implements RuleInterface
{
    public const string IN_MESSAGE_ID = 'validation.in';

    public string $name {
        get => 'in';
    }

    private readonly array $allowed;

    /**
     * @param array<int, mixed> $allowed Allowed values
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        #[\SensitiveParameter] array $allowed,
        private readonly bool $strict = true,
    ) {
        $this->allowed = ValidationData::snapshotArray($allowed);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        ValidationData::assertAcyclic($value);
        return $this->matchesSnapshot($value);
    }

    private function matchesSnapshot(#[\SensitiveParameter] mixed $value): bool
    {
        return in_array($value, $this->allowed, $this->strict);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($field->present && $this->matchesSnapshot($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::IN_MESSAGE_ID, [
            'values' => implode(', ', array_map($this->stringify(...), $this->allowed)),
        ]);

        return new Violations(...$violations);
    }

    private function stringify(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_null($value)) {
            return 'null';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }
        return gettype($value);
    }

    public static function getMessages(): array
    {
        return [
            self::IN_MESSAGE_ID => 'The value must be one of: :values.',
        ];
    }
}
