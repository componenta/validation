<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Shared non-empty value semantics; false and zero are filled. */
final class ValuePresence
{
    public static function isFilled(#[\SensitiveParameter] mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== []
            && (!is_string($value) || trim($value) !== '');
    }
}
