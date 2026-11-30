<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;
use Attribute;

use Componenta\Clock\Clock;
use Componenta\Clock\DateTimeParser;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * DateFormat rule: date string must match a specific format.
 *
 * Uses PHP's DateTime::createFromFormat() for validation.
 *
 * Example:
 *   new DateFormat('Y-m-d') // 2024-01-15
 *   new DateFormat('d/m/Y') // 15/01/2024
 *   new DateFormat('Y-m-d H:i:s') // 2024-01-15 14:30:00
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class DateFormat implements RuleInterface
{
    public const string NOT_STRING_MESSAGE_ID = 'validation.date_format.not_string';
    public const string INVALID_FORMAT_MESSAGE_ID = 'validation.date_format.invalid_format';

    public string $name {
        get => 'date_format';
    }

    public function __construct(
        private readonly string $format,
    ) {
        DateTimeParser::assertFormat($format);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && DateTimeParser::tryParseFormat($this->format, $value, (new Clock())->now()->getTimezone()) !== null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_string($value)) {
            $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new Violations(...$violations);
        }

        if (DateTimeParser::tryParseFormat($this->format, $value, $context->now->getTimezone()) === null) {
            $violations[] = new Violation($path, self::INVALID_FORMAT_MESSAGE_ID, [
                'format' => $this->format,
            ]);
            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_STRING_MESSAGE_ID => 'Value must be a string, :type given.',
            self::INVALID_FORMAT_MESSAGE_ID => 'The date must match the format :format.',
        ];
    }
}
