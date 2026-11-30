<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;

/** Immutable configured message dictionary with lazy formatting at the error boundary. */
final readonly class MessageFormatter implements MessageFormatterInterface
{
    public function __construct(private DictionaryInterface $dictionary) {}

    /** @param list<string> $locales */
    public static function fromDefaults(array $locales = ['en_US']): self
    {
        return new self(Dictionary::fromDefaults($locales));
    }

    public function format(Violation $violation, string $locale): string
    {
        $messageId = $violation->messageId;
        $template = $this->dictionary->find($messageId, $locale);
        if ($template === null) {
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
            $template,
        ) ?? throw new \RuntimeException('Unable to format validation message.');
    }

    /**
     * Format in evaluation order and group by canonical field path.
     * @return array<array-key, non-empty-list<string>>
     */
    public function formatAll(Violations $violations, string $locale): array
    {
        $messages = [];
        foreach ($violations as $violation) {
            $messages[$violation->path->value][] = $this->format($violation, $locale);
        }
        return $messages;
    }
}
