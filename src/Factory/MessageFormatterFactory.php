<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Config\Config;
use Componenta\Validation\ConfigKey;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\DictionaryInterface;
use Componenta\Validation\Formatter\MessageFormatter;
use Psr\Container\ContainerInterface;

/**
 * Factory for creating MessageFormatter instance.
 *
 * Creates formatter with dictionary from config or default messages.
 */
final readonly class MessageFormatterFactory
{
    public function __invoke(ContainerInterface $container): MessageFormatter
    {
        /** @var Config $config */
        $config = $container->get(Config::class);

        if ($container->has(DictionaryInterface::class)) {
            return new MessageFormatter($container->get(DictionaryInterface::class));
        }

        $messages = $config->array(ConfigKey::DICTIONARY, []);
        $dictionary = $messages === []
            ? Dictionary::fromDefaults($config->array(ConfigKey::USED_LOCALES, [ConfigKey::LOCALE_EN, ConfigKey::LOCALE_RU]))
            : new Dictionary($messages);

        return new MessageFormatter($dictionary);
    }
}
