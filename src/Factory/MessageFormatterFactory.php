<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Validation\ConfigKey;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\DictionaryInterface;
use Componenta\Validation\Formatter\MessageFormatter;

/**
 * Factory for creating MessageFormatter instance.
 *
 * Creates formatter with dictionary from config or default messages.
 */
final readonly class MessageFormatterFactory
{
    public function __invoke(ContainerValue $container): MessageFormatter
    {
        $dictionary = $container->findService(DictionaryInterface::class);
        if ($dictionary !== null) {
            return new MessageFormatter($dictionary);
        }

        $config = $container->config;
        $messages = $config->array(ConfigKey::DICTIONARY, []);
        $dictionary = $messages === []
            ? Dictionary::fromDefaults($config->array(ConfigKey::USED_LOCALES, [ConfigKey::LOCALE_EN, ConfigKey::LOCALE_RU]))
            : new Dictionary($messages);

        return new MessageFormatter($dictionary);
    }
}
