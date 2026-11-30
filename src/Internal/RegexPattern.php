<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Exception\ValidationLimitExceeded;
use InvalidArgumentException;
use RuntimeException;

/** @internal A configured PCRE pattern. Invalid UTF-8 is not a non-match. */
final readonly class RegexPattern
{
    public function __construct(#[\SensitiveParameter] private string $pattern)
    {
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException('Invalid regular expression.');
        }
    }

    /** null indicates malformed input for a UTF-8 pattern. */
    public function match(#[\SensitiveParameter] string $value): ?bool
    {
        $result = @preg_match($this->pattern, $value);
        if ($result !== false) {
            return $result === 1;
        }
        return match (preg_last_error()) {
            PREG_BAD_UTF8_ERROR => null,
            PREG_BACKTRACK_LIMIT_ERROR => throw new ValidationLimitExceeded('pcre.backtrack'),
            PREG_RECURSION_LIMIT_ERROR => throw new ValidationLimitExceeded('pcre.recursion'),
            PREG_JIT_STACKLIMIT_ERROR => throw new ValidationLimitExceeded('pcre.jitStack'),
            default => throw new RuntimeException('Regular expression execution failed: ' . preg_last_error_msg()),
        };
    }
}
