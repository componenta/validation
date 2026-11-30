<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * IsArray rule: value must be an array.
 *
 * Optionally can require a list (sequential numeric keys starting from 0).
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsArray implements RuleInterface
{
    public const string NOT_ARRAY_MESSAGE_ID = 'validation.is_array.not_array';
    public const string NOT_LIST_MESSAGE_ID = 'validation.is_array.not_list';

    public string $name {
        get => 'is_array';
    }

    /**
     * @param bool $list Require a list (array_is_list)
     */
    public function __construct(
        private readonly bool $list = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        if ($this->list && !array_is_list($value)) {
            return false;
        }
        return true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_array($value)) {
            $violations[] = new Violation($path, self::NOT_ARRAY_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new Violations(...$violations);
        }

        if ($this->list && !array_is_list($value)) {
            $violations[] = new Violation($path, self::NOT_LIST_MESSAGE_ID);
            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ARRAY_MESSAGE_ID => 'The value must be an array.',
            self::NOT_LIST_MESSAGE_ID => 'The value must be a list.',
        ];
    }
}
