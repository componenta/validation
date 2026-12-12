<?php

declare(strict_types=1);

namespace Componenta\Validation\Factory;

use Componenta\Config\ContainerValue;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Rule\RuleFactory;
use Cycle\Database\DatabaseInterface;

/** Creates a RuleFactory with optional database, MIME, password policy and image metadata services. */
final readonly class RuleFactoryFactory
{
    public function __invoke(ContainerValue $container): RuleFactory
    {
        return new RuleFactory(
            $container->find(DatabaseInterface::class),
            $container->find(MimeTypeDetectorInterface::class),
            $container->find(PasswordValidatorInterface::class),
            $container->find(ImageMetadataReaderInterface::class) ?? new NativeImageMetadataReader(),
        );
    }
}
