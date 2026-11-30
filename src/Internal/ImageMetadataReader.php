<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * @internal Bounded raster header inspection. Does not decode image pixels,
 * establish full file integrity, or trust the client filename/media type.
 */
final class ImageMetadataReader
{
    private const int MAX_HEADER_BYTES = 1048576;
    private const array SUPPORTED_TYPES = [
        IMAGETYPE_JPEG,
        IMAGETYPE_PNG,
        IMAGETYPE_GIF,
        IMAGETYPE_WEBP,
        IMAGETYPE_AVIF,
        IMAGETYPE_BMP,
    ];

    public static function inspect(#[\SensitiveParameter] mixed $value): ?ImageMetadata
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return null;
        }
        $stream = $value->getStream();
        if (!$stream->isReadable() || !$stream->isSeekable()) {
            throw new RuntimeException('Image header inspection requires a readable, seekable stream.');
        }
        $position = $stream->tell();
        try {
            $stream->rewind();
            $bytes = '';
            while (strlen($bytes) < self::MAX_HEADER_BYTES && !$stream->eof()) {
                $remaining = self::MAX_HEADER_BYTES - strlen($bytes);
                $chunk = $stream->read(min(8192, $remaining));
                if ($chunk === '') {
                    if ($stream->eof()) {
                        break;
                    }
                    throw new RuntimeException('Image stream made no read progress.');
                }
                if (strlen($chunk) > $remaining) {
                    throw new RuntimeException('Image stream returned more bytes than requested.');
                }
                $bytes .= $chunk;
            }
            if ($bytes === '') {
                return null;
            }
            $metadata = self::readHeader($bytes);
            if ($metadata === false || !in_array($metadata[2], self::SUPPORTED_TYPES, true)
                || $metadata[0] < 1 || $metadata[1] < 1
            ) {
                return null;
            }
            return new ImageMetadata($metadata[0], $metadata[1], $metadata['mime']);
        } finally {
            $stream->seek($position);
        }
    }

    /** Native header diagnostics must not invoke an application's throwing error handler. */
    private static function readHeader(#[\SensitiveParameter] string $bytes): array|false
    {
        // This native string-only operation does not call stream methods or
        // application callbacks. Restore the handler even if the parser throws.
        set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
        try {
            return getimagesizefromstring($bytes);
        } finally {
            restore_error_handler();
        }
    }
}
