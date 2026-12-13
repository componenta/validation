<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Image\Metadata\ImageMetadata;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Validation\Rule\ChecksUploadedFile;

/** @internal Adapter for validation rules accepting successful PSR-7 uploads. */
final class UploadedImageMetadataReader
{
    use ChecksUploadedFile;

    public static function inspect(#[\SensitiveParameter] mixed $value, ImageMetadataReaderInterface $reader): ?ImageMetadata
    {
        if (!self::isSuccessfulUpload($value)) {
            return null;
        }

        return $reader->read($value->getStream());
    }
}
