<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Image\Metadata\ImageMetadata;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Psr\Http\Message\UploadedFileInterface;

/** @internal Adapter for validation rules accepting successful PSR-7 uploads. */
final class UploadedImageMetadataReader
{
    public static function inspect(#[\SensitiveParameter] mixed $value): ?ImageMetadata
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return null;
        }

        return (new NativeImageMetadataReader())->read($value->getStream());
    }
}
