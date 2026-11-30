<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use BackedEnum;
use UnitEnum;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** An enum case or its exact backing value; unit enums accept exact case names. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Enum implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.enum.invalid';

    public string $name {
        get => 'enum';
    }

    /** @var list<int|string> */
    private readonly array $values;

    /** @param class-string<UnitEnum> $enum */
    public function __construct(private readonly string $enum)
    {
        if (!enum_exists($enum)) {
            throw new \InvalidArgumentException('Expected an enum class.');
        }
        $this->values = array_map(
            static fn (UnitEnum $case): int|string => $case instanceof BackedEnum ? $case->value : $case->name,
            $enum::cases(),
        );
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $value instanceof $this->enum
            || ((is_int($value) || is_string($value)) && in_array($value, $this->values, true));
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::INVALID_MESSAGE_ID => 'The value must be a case of the configured enum.'];
    }
}
