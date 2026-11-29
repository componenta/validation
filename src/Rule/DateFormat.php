<?php

namespace Componenta\Validation\Rule;
use Attribute;

use DateTimeImmutable;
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
    ) {}

    public function __invoke(mixed $value): bool
    {
        if (!is_string($value) || str_contains($value, "\0")) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat($this->format, $value);
        $errors = DateTimeImmutable::getLastErrors();

        if ($date === false || ($errors && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return false;
        }

        return $date->format($this->format) === $value;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_string($value)) {
            $violations[] = new Violation($path, self::NOT_STRING_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new RuleFailure(...$violations);
        }

        if (!$this($value)) {
            $violations[] = new Violation($path, self::INVALID_FORMAT_MESSAGE_ID, [
                'format' => $this->format,
            ]);
            return new RuleFailure(...$violations);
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
