<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

/** The message configuration cannot render a detached violation. */
interface MessageFormattingExceptionInterface extends \Throwable
{
    public string $messageId { get; }

    public string $locale { get; }
}
