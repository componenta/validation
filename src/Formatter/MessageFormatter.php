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
        // Match a complete identifier rather than replacing arbitrary prefixes.
        // Leave unknown placeholders intact and never interpret replacement text.
        return preg_replace_callback(
            '/:([a-zA-Z_][a-zA-Z_0-9]*)/',
            static function (array $match) use ($placeholders): string {
                if (!array_key_exists($match[1], $placeholders)) {
                    return $match[0];
                }

                return match ($placeholders[$match[1]]) {
                    null => 'NULL',
                    true => 'true',
                    false => 'false',
                    default => (string) $placeholders[$match[1]],
                };
            },
            $this->dictionary[$locale][$messageId],
        ) ?? throw new \RuntimeException('Unable to format validation message.');
    }
}
