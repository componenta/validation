<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\ArrayKeys;

/** Validate key membership without inspecting the associated values. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class RequiredKeys implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.required_keys';
    private readonly ArrayKeys $keys;

    public string $name { get => 'required_keys'; }

    /** @param list<int|string> $keys */
    public function __construct(array $keys)
    {
        if ($keys === []) {
            throw new \InvalidArgumentException('At least one key is required.');
        }
        $this->keys = new ArrayKeys($keys);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_array($value) && array_diff_key($this->keys->set, $value) === [];
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value)
            ? true
            : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'All configured keys must be present.'];
    }
}
