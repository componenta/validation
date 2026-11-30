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
 * NotIn rule: value must not be one of the forbidden values.
 *
 * Uses strict comparison by default.
 *
 * Example:
 *   new NotIn(['admin', 'root', 'system'])
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class NotIn implements RuleInterface
{
    public const string NOT_IN_MESSAGE_ID = 'validation.not_in';

    public string $name {
        get => 'not_in';
    }

    private readonly array $forbidden;

    /**
     * @param array<int, mixed> $forbidden Forbidden values
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        #[\SensitiveParameter] array $forbidden,
        private readonly bool $strict = true,
    ) {
        $this->forbidden = ValidationData::snapshotArray($forbidden);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        ValidationData::assertAcyclic($value);
        return $this->matchesSnapshot($value);
    }

    private function matchesSnapshot(#[\SensitiveParameter] mixed $value): bool
    {
        return !in_array($value, $this->forbidden, $this->strict);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($field->present && $this->matchesSnapshot($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_IN_MESSAGE_ID, [
            'values' => implode(', ', array_map($this->stringify(...), $this->forbidden)),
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
            self::NOT_IN_MESSAGE_ID => 'The value must not be one of: :values.',
        ];
    }
}
