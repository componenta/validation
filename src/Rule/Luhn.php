<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Check the Luhn checksum of an ASCII digit string. Does not verify account/card existence. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Luhn implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.luhn';
    public string $name { get => 'luhn'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value) || strlen($value) < 2 || strspn($value, '0123456789') !== strlen($value)) {
            return false;
        }
        $sum = 0;
        $double = false;
        for ($i = strlen($value) - 1; $i >= 0; --$i) {
            $digit = ord($value[$i]) - 48;
            if ($double) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum = ($sum + $digit) % 10;
            $double = !$double;
        }
        return $sum === 0;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must have a valid Luhn checksum.'];
    }
}
