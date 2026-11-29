<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Exact scalar/null identity. A missing field never matches even a null literal. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Literal implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.literal';
    public string $name { get => 'literal'; }

    public function __construct(#[\SensitiveParameter] private readonly int|float|string|bool|null $expected)
    {
        if (is_float($expected) && !is_finite($expected)) {
            throw new \InvalidArgumentException('Literal must be finite.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $value === $this->expected;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return $field->present && $this($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must equal the configured literal.'];
    }
}
