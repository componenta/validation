<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use Componenta\Validation\ConfigKey;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\MessageFormatterInterface;
use InvalidArgumentException;

/** A detached error with lazy formatting; no execution context is retained. */
final class ErrorMessage implements ErrorMessageInterface
{
    private ?string $message = null;
    public readonly Violation $violation;
    private readonly string $locale;
    private readonly ?MessageFormatterInterface $formatter;

    public string $messageId {
        get => $this->violation->messageId;
    }

    /** @var array<string, scalar|null> */
    public array $placeholders {
        get => $this->violation->parameters;
    }

    /**
     * Transitional constructor for the existing rule contract. Extract only
     * formatting metadata, never retain the supplied context.
     */
    public function __construct(
        #[\SensitiveParameter] ContextInterface $context,
        string $messageId,
        #[\SensitiveParameter] array $placeholders = [],
    ) {
        $path = $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE);
        if (!is_string($path) || $path === '') {
            $field = $context->getAttribute(ContextInterface::CURRENT_FIELD_ATTRIBUTE);
            $path = is_string($field) && $field !== ''
                ? (string) FieldPath::fromSegments([$field])
                : '';
        }

        $formatter = $context->getAttribute(ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE);
        if ($formatter !== null && !$formatter instanceof MessageFormatterInterface) {
            throw new InvalidArgumentException('Invalid message formatter.');
        }

        $this->violation = new Violation(FieldPath::fromString($path), $messageId, $placeholders);
        $this->locale = (string) $context->getAttribute(ContextInterface::LOCALE_ATTRIBUTE, ConfigKey::LOCALE_EN);
        $this->formatter = $formatter;
    }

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
