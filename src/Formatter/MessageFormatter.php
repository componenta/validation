<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\Violation;
use InvalidArgumentException;

/** Immutable configured message dictionary with lazy formatting at the error boundary. */
final readonly class MessageFormatter implements MessageFormatterInterface
{
    /** @var array<string, array<string, string>> */
    private array $dictionary;

    /** @param array<string, array<string, string>> $dictionary */
    public function __construct(array $dictionary)
    {
        $owned = [];
        foreach ($dictionary as $locale => $messages) {
            if (!is_string($locale) || $locale === '' || !is_array($messages)) {
                throw new InvalidArgumentException('Invalid message dictionary locale.');
            }
            $owned[$locale] = [];
            foreach ($messages as $id => $template) {
                if (!is_string($id) || $id === '' || !is_string($template)) {
                    throw new InvalidArgumentException('Invalid message dictionary entry.');
                }
                $owned[$locale][$id] = $template;
            }
        }
        $this->dictionary = $owned;
    }

    public static function fromDefaults(): self
    {
        return new self(Dictionary::fromDefaults());
    }

    /** @param array<string, string> $messages */
    public function withMessages(string $locale, array $messages): self
    {
        $dictionary = $this->dictionary;
        $dictionary[$locale] = array_replace($dictionary[$locale] ?? [], $messages);
        return new self($dictionary);
    }

    public function withMessage(string $locale, string $messageId, string $template): self
    {
        return $this->withMessages($locale, [$messageId => $template]);
    }

    public function format(Violation $violation, string $locale): string
    {
        $messageId = $violation->messageId;
        if (!isset($this->dictionary[$locale][$messageId])) {
            throw new MessageNotFoundException(sprintf(
                'Message "%s" not found for locale "%s"',
                $messageId,
                $locale,
            ));
        }

        $placeholders = $violation->parameters + [
            'attribute' => $violation->path->value === '' ? 'attribute' : $violation->path->value,
        ];
        $replacements = [];
        foreach ($placeholders as $key => $value) {
            $replacements[':' . $key] = is_scalar($value) ? (string) $value : 'NULL';
        }

        return strtr($this->dictionary[$locale][$messageId], $replacements);
    }
}
