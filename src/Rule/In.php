<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\Internal\MembershipSet;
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

    private readonly MembershipSet $membership;

    /**
     * @param array<array-key, mixed> $allowed Allowed values
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        #[\SensitiveParameter] array $allowed,
        bool $strict = true,
    ) {
        $this->membership = new MembershipSet($allowed, $strict);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        ValidationData::assertAcyclic($value);
        return $this->membership->contains($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($field->present && $this->membership->contains($value, $context->budget)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::IN_MESSAGE_ID, [
            'values' => $this->membership->describe(),
        ]);

        return new Violations(...$violations);
    }

    /** @return array{array<array-key, mixed>, bool} */
    public function __serialize(): array
    {
        // Persist only the rule configuration, never a derived diagnostic cache.
        return [$this->membership->values, $this->membership->strict];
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
