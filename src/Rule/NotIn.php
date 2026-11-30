<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\MembershipLabel;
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

    /** @var array<array-key, mixed> */
    private readonly array $forbidden;
    private readonly MembershipLabel $label;

    /**
     * @param array<array-key, mixed> $forbidden Forbidden values
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        #[\SensitiveParameter] array $forbidden,
        private readonly bool $strict = true,
    ) {
        $this->forbidden = ValidationData::snapshotArray($forbidden);
        $this->label = new MembershipLabel($this->forbidden);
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
            'values' => $this->label->value(),
        ]);

        return new Violations(...$violations);
    }

    /** @return array{array<array-key, mixed>, bool} */
    public function __serialize(): array
    {
        // Persist only the rule configuration, never a derived diagnostic cache.
        return [$this->forbidden, $this->strict];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        if (!array_is_list($data) || count($data) !== 2 || !is_array($data[0]) || !is_bool($data[1])) {
            throw new \InvalidArgumentException('Invalid serialized membership rule.');
        }
        $this->__construct($data[0], $data[1]);
    }
}
