<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Shared non-empty value semantics; false and zero are filled. */
final class ValuePresence
{
    public static function isFilled(#[\SensitiveParameter] mixed $value): bool
    {
        if ($value === null || $value === []) {
            return false;
        }
        if (!is_string($value)) {
            return true;
        }

        // Fast path for ASCII input. Retain the historical treatment of NUL
        // while adding form feed and the Unicode White_Space characters.
        $offset = strspn($value, " \t\n\r\0\x0B\x0C");
        if ($offset === strlen($value)) {
            return false;
        }
        if (ord($value[$offset]) < 128) {
            return true;
        }

        // Invalid UTF-8 is nonempty data, not absence; encoding validation
        // belongs to the rule that requires valid text.
        return preg_match('/\G[\p{Z}\x00\x09-\x0D\x{0085}]*+\z/u', $value, offset: $offset) !== 1;
    }
}
