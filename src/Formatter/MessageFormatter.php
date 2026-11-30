<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\MissingMessageParameterException;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;

/** Formats detached violations using an explicitly selected message dictionary and locale. */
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
            throw new MessageNotFoundException($messageId, $locale);
        }

        $placeholders = $violation->parameters + [
            'attribute' => $violation->path->value === '' ? 'attribute' : $violation->path->value,
        ];
        // A doubled colon is a literal colon. Match complete identifiers and
        // never interpret replacement text as another template.
        return preg_replace_callback(
            '/::|:([a-zA-Z_][a-zA-Z_0-9]*)/',
            static function (array $match) use ($placeholders, $messageId, $locale): string {
                if ($match[0] === '::') {
                    return ':';
                }
                if (!array_key_exists($match[1], $placeholders)) {
                    throw new MissingMessageParameterException($messageId, $locale, $match[1]);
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
