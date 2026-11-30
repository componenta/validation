<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Case-sensitive literal matching; at least one configured non-empty string must match. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class StartsWith implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.starts_with';
    /** @var non-empty-list<string> */
    private readonly array $needles;
    public string $name { get => 'starts_with'; }

    public function __construct(string $needle, string ...$needles)
    {
        $values = [$needle, ...array_values($needles)];
        if (in_array('', $values, true)) {
            throw new \InvalidArgumentException('Matching strings must not be empty.');
        }
        $this->needles = $values;
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        foreach ($this->needles as $needle) {
            if (str_starts_with($value, $needle)) {
                return true;
            }
        }
        return false;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must start with an allowed prefix.'];
    }
}
