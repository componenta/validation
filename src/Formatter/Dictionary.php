<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

use Componenta\Validation\ConfigKey;
use InvalidArgumentException;

/** Loads bundled dictionaries only. Custom dictionaries are passed to MessageFormatter. */
final class Dictionary
{
    private const array BUNDLED = [
        ConfigKey::LOCALE_EN => 'en_US.php',
        ConfigKey::LOCALE_RU => 'ru_RU.php',
        ConfigKey::LOCALE_FR => 'fr_FR.php',
        ConfigKey::LOCALE_DE => 'de_DE.php',
        ConfigKey::LOCALE_ES => 'es_ES.php',
        'es_US' => 'es_US.php',
    ];

    /** @param list<string> $locales
     * @return array<string, array<string, string>>
     */
    public static function load(array $locales): array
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
        return $dictionary;
    }

    public static function fromDefaults(): array
    {
        return self::load([ConfigKey::LOCALE_EN]);
    }

    public static function loadAll(): array
    {
        return self::load([
            ConfigKey::LOCALE_EN,
            ConfigKey::LOCALE_FR,
            ConfigKey::LOCALE_DE,
            ConfigKey::LOCALE_RU,
            ConfigKey::LOCALE_ES,
        ]);
    }
}
