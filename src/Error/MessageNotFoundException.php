<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

final class MessageNotFoundException extends \OutOfBoundsException implements MessageFormattingExceptionInterface
{
    public function __construct(
        public readonly string $messageId,
        public readonly string $locale,
    ) {
        parent::__construct(sprintf('Message "%s" not found for locale "%s"', $messageId, $locale));
    }
}
