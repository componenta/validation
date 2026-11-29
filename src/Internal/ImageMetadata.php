<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

/** @internal Encoded raster dimensions (before EXIF orientation). */
final readonly class ImageMetadata
{
    public function __construct(public int $width, public int $height, public string $mimeType)
    {
    }
}
