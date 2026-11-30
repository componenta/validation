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

        // Scan only complete Unicode White_Space encodings and the historical
        // NUL byte. A non-whitespace or malformed sequence is filled data.
        // Do not depend on global PCRE limits or mbstring settings.
        $length = strlen($value);
        $offset = 0;
        while ($offset < $length) {
            $offset += strspn($value, " \t\n\r\0\x0B\x0C", $offset);
            if ($offset === $length) {
                return false;
            }

            $width = match ($value[$offset]) {
                "\xC2" => match ($value[$offset + 1] ?? '') {
                    "\x85", "\xA0" => 2,
                    default => 0,
                },
                "\xE1", "\xE2", "\xE3" => match (substr($value, $offset, 3)) {
                    "\u{1680}", "\u{2000}", "\u{2001}", "\u{2002}", "\u{2003}",
                    "\u{2004}", "\u{2005}", "\u{2006}", "\u{2007}", "\u{2008}",
                    "\u{2009}", "\u{200A}", "\u{2028}", "\u{2029}", "\u{202F}",
                    "\u{205F}", "\u{3000}" => 3,
                    default => 0,
                },
                default => 0,
            };
            if ($width === 0) {
                return true;
            }
            $offset += $width;
        }

        return false;
    }
}
