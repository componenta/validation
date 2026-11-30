<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** Semantic Versioning 2.0.0 syntax, without version comparison or integer conversion. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class SemVer implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.semver';
    public string $name { get => 'semver'; }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }
        $parts = explode('+', $value, 2);
        if (isset($parts[1]) && !$this->identifiers($parts[1], false)) {
            return false;
        }
        $version = explode('-', $parts[0], 2);
        if (isset($version[1]) && !$this->identifiers($version[1], true)) {
            return false;
        }
        $core = explode('.', $version[0], 4);
        return count($core) === 3 && array_all($core, self::number(...));
    }

    private static function number(string $part): bool
    {
        return $part !== '' && strspn($part, '0123456789') === strlen($part)
            && ($part === '0' || $part[0] !== '0');
    }

    private function identifiers(string $list, bool $prerelease): bool
    {
        // An untrusted string can contain millions of separators. Scan
        // identifier spans without allocating an array of every segment.
        $end = strlen($list);
        $offset = 0;
        while ($offset < $end) {
            $length = strspn($list, '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-', $offset);
            if ($length === 0) {
                return false;
            }
            if ($prerelease && $length > 1 && $list[$offset] === '0'
                && strspn($list, '0123456789', $offset, $length) === $length
            ) {
                return false;
            }
            $offset += $length;
            if ($offset === $end) {
                return true;
            }
            if ($list[$offset] !== '.') {
                return false;
            }
            ++$offset;
        }
        return false;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The value must be a valid semantic version.'];
    }
}
