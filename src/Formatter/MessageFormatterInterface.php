<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\Error\MessageFormattingExceptionInterface;
use Componenta\Validation\Error\Violation;

/** Format detached validation metadata, not an execution context. */
interface MessageFormatterInterface
{
    /** @throws MessageFormattingExceptionInterface When the message or a required parameter is missing. */
    public function format(Violation $violation, string $locale): string;
}
