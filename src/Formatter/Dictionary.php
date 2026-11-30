<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\ConfigKey;
use InvalidArgumentException;

/** Immutable array-backed source of message templates. */
final readonly class Dictionary implements DictionaryInterface
{
    private const array BUNDLED = [
        ConfigKey::LOCALE_EN => 'en_US.php',
        ConfigKey::LOCALE_RU => 'ru_RU.php',
        ConfigKey::LOCALE_FR => 'fr_FR.php',
        ConfigKey::LOCALE_DE => 'de_DE.php',
        ConfigKey::LOCALE_ES => 'es_ES.php',
        'es_US' => 'es_US.php',
    ];

    /** @var array<string, array<string, string>> */
    public array $messages;

    /** @param array<array-key, mixed> $messages Unchecked locale-to-template map. */
    public function __construct(array $messages)
    {
        $owned = [];
        foreach ($messages as $locale => $templates) {
            if (!is_string($locale) || $locale === '' || !is_array($templates)) {
                throw new InvalidArgumentException('Invalid message dictionary locale.');
            }
            $owned[$locale] = [];
            foreach ($templates as $id => $template) {
                if (!is_string($id) || $id === '' || !is_string($template)) {
                    throw new InvalidArgumentException('Invalid message dictionary entry.');
                }
                $owned[$locale][$id] = $template;
            }
        }
        $this->messages = $owned;
    }

    public function find(string $messageId, string $locale): ?string
    {
        return $this->messages[$locale][$messageId] ?? null;
    }

    /** @param array<string, string> $messages Overrides or extends one locale only. */
    public function withMessages(string $locale, array $messages): self
    {
        $dictionary = $this->messages;
        $dictionary[$locale] = array_replace($dictionary[$locale] ?? [], $messages);
        return new self($dictionary);
    }

    /** @param array<array-key, mixed> $locales */
    public static function fromDefaults(array $locales = [ConfigKey::LOCALE_EN]): self
    {
        $dictionary = [];
        $dir = dirname(__DIR__, 2) . '/dictionary';
        // Validate every requested locale before including any file.
        foreach ($locales as $locale) {
            if (!is_string($locale) || !isset(self::BUNDLED[$locale])) {
                throw new InvalidArgumentException('Unknown bundled validation locale.');
            }
        }
        foreach ($locales as $locale) {
            $dictionary[$locale] = require $dir . '/' . self::BUNDLED[$locale];
        }
        return new self($dictionary);
    }

    public static function loadAll(): self
    {
        return self::fromDefaults([
            ConfigKey::LOCALE_EN,
            ConfigKey::LOCALE_FR,
            ConfigKey::LOCALE_DE,
            ConfigKey::LOCALE_RU,
            ConfigKey::LOCALE_ES,
        ]);
    }
}
