<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use Componenta\Validation\ConfigKey;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\MessageFormatterInterface;

/** Detached error with lazy formatting; no execution context is retained. */
final class ErrorMessage implements ErrorMessageInterface
{
    private ?string $message = null;

    public string $messageId {
        get => $this->violation->messageId;
    }

    /** @var array<string, scalar|null> */
    public array $placeholders {
        get => $this->violation->parameters;
    }

    public function __construct(
        public readonly Violation $violation,
        private readonly string $locale = ConfigKey::LOCALE_EN,
        private readonly ?MessageFormatterInterface $formatter = null,
    ) {}

    public function toString(): string
    {
        if ($this->message === null) {
            $formatter = $this->formatter ?? MessageFormatter::fromDefaults();
            $this->message = $formatter->format($this->violation, $this->locale);
        }
        return $this->message;
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
