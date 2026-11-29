<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\Violation;

/** Format detached validation metadata, not an execution context. */
interface MessageFormatterInterface
{
    /** @throws MessageNotFoundException When the message is absent from the requested locale. */
    public function format(Violation $violation, string $locale): string;
}
