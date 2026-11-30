<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Compact ISBN-10 or ISBN-13 with a valid checksum. Does not check assignment or publisher registration. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Isbn implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.isbn';
    public string $name { get => 'isbn'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        if (preg_match('/\A[0-9]{9}[0-9X]\z/', $value) === 1) {
            $sum = 0;
            for ($i = 0; $i < 10; ++$i) {
                $digit = $value[$i] === 'X' ? 10 : ord($value[$i]) - 48;
                $sum += (10 - $i) * $digit;
            }
            return $sum % 11 === 0;
        }
        if (preg_match('/\A97[89][0-9]{10}\z/', $value) !== 1 || str_starts_with($value, '9790')) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 13; ++$i) {
            $sum += (ord($value[$i]) - 48) * ($i % 2 === 0 ? 1 : 3);
        }
        return $sum % 10 === 0;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a valid compact ISBN.'];
    }
}
