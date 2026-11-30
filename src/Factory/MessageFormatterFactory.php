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
        if ($container->has(DictionaryInterface::class)) {
            $dictionary = $container->get(DictionaryInterface::class);
            if (!$dictionary instanceof DictionaryInterface) {
                throw new \InvalidArgumentException(sprintf(
                    '%s service must implement %s.',
                    DictionaryInterface::class,
                    DictionaryInterface::class,
                ));
            }
            return new MessageFormatter($dictionary);
        }

        $config = $container->get(Config::class);
        if (!$config instanceof Config) {
            throw new \InvalidArgumentException('Validation formatter requires a Config service.');
        }

        $messages = $config->array(ConfigKey::DICTIONARY, []);
        $dictionary = $messages === []
            ? Dictionary::fromDefaults($config->array(ConfigKey::USED_LOCALES, [ConfigKey::LOCALE_EN, ConfigKey::LOCALE_RU]))
            : new Dictionary($messages);

        return new MessageFormatter($dictionary);
    }
}
