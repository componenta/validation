<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

final class MissingMessageParameterException extends \RuntimeException implements MessageFormattingExceptionInterface
{
    public function __construct(
        public readonly string $messageId,
        public readonly string $locale,
        public readonly string $parameter,
    ) {
        parent::__construct(sprintf('Message "%s" in locale "%s" requires parameter "%s".', $messageId, $locale, $parameter));
    }
}
