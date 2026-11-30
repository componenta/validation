<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;
use Componenta\Number\NumberParser;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * IsInt rule: value must be an integer.
 *
 * Accepts:
 * - PHP int type
 * - Finite integral values representable as a native PHP int, including decimal/exponent strings.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsInt implements RuleInterface
{
    public const string NOT_INT_MESSAGE_ID = 'validation.is_int.not_int';

    public string $name {
        get => 'is_int';
    }

    /**
     * @param bool $strict Only accept PHP int type (not numeric strings)
     */
    public function __construct(
        private readonly bool $strict = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        return $this->strict
            ? is_int($value)
            : NumberParser::tryParseInt($value) !== null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_INT_MESSAGE_ID, [
            'type' => get_debug_type($value),
        ]);

        return new Violations(...$violations);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_INT_MESSAGE_ID => 'The value must be an integer.',
        ];
    }
}
