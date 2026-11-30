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
        // Invalid pattern diagnostics are configuration errors, independent
        // of the application's warning handler. The native compile/check
        // operation invokes no user callbacks; restore the handler promptly.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            $result = preg_match($pattern, '');
        } finally {
            restore_error_handler();
        }
        if ($result === false && !in_array(preg_last_error(), [
            PREG_BACKTRACK_LIMIT_ERROR,
            PREG_RECURSION_LIMIT_ERROR,
            PREG_JIT_STACKLIMIT_ERROR,
        ], true)) {
            throw new InvalidArgumentException('Invalid regular expression.');
        }
        // The probe also executes the pattern against an empty subject.
        // A runtime limit error proves that compilation succeeded. Enforce
        // the actual execution limits when matching the caller's value.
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
