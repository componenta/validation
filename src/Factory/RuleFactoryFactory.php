<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Rule\RuleFactory;
use Cycle\Database\DatabaseInterface;
use Psr\Container\ContainerInterface;

/** Creates a RuleFactory with optional database, MIME, password policy and image metadata services. */
final readonly class RuleFactoryFactory
{
    public function __invoke(ContainerInterface $container): RuleFactory
    {
        $database = null;
        if ($container->has(DatabaseInterface::class)) {
            $database = $container->get(DatabaseInterface::class);
            if (!$database instanceof DatabaseInterface) {
                throw new \InvalidArgumentException(sprintf(
                    '%s service must implement %s.',
                    DatabaseInterface::class,
                    DatabaseInterface::class,
                ));
            }
        }

        $detector = null;
        if ($container->has(MimeTypeDetectorInterface::class)) {
            $detector = $container->get(MimeTypeDetectorInterface::class);
            if (!$detector instanceof MimeTypeDetectorInterface) {
                throw new \InvalidArgumentException(sprintf(
                    '%s service must implement %s.',
                    MimeTypeDetectorInterface::class,
                    MimeTypeDetectorInterface::class,
                ));
            }
        }

        $passwordValidator = null;
        if ($container->has(PasswordValidatorInterface::class)) {
            $passwordValidator = $container->get(PasswordValidatorInterface::class);
            if (!$passwordValidator instanceof PasswordValidatorInterface) {
                throw new \InvalidArgumentException(sprintf(
                    '%s service must implement %s.',
                    PasswordValidatorInterface::class,
                    PasswordValidatorInterface::class,
                ));
            }
        }

        $reader = $container->has(ImageMetadataReaderInterface::class)
            ? $container->get(ImageMetadataReaderInterface::class)
            : new NativeImageMetadataReader();
        if (!$reader instanceof ImageMetadataReaderInterface) {
            throw new \InvalidArgumentException(sprintf(
                '%s service must implement %s.',
                ImageMetadataReaderInterface::class,
                ImageMetadataReaderInterface::class,
            ));
        }

        return new RuleFactory($database, $detector, $passwordValidator, $reader);
    }
}
