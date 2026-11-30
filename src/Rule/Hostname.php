<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** ASCII LDH hostname syntax (RFC 1035/1123), including single labels and an optional root dot. No DNS lookup or IDNA conversion. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Hostname implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.hostname';
    public string $name { get => 'hostname'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value) || $value === '' || strlen($value) > 254) {
            return false;
        }
        $host = str_ends_with($value, '.') ? substr($value, 0, -1) : $value;
        if (strlen($host) > 253 || $host === '') {
            return false;
        }
        $labels = explode('.', $host);
        if (strspn($labels[array_key_last($labels)], '0123456789') === strlen($labels[array_key_last($labels)])) {
            return false;
        }
        foreach ($labels as $label) {
            if (preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/', $label) !== 1) {
                return false;
            }
        }
        return true;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a valid ASCII hostname.'];
    }
}
