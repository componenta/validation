<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Psr\Http\Message\UploadedFileInterface;

/** Checks PSR-7 uploads without reading file contents or metadata. */
trait ChecksUploadedFile
{
    /** @phpstan-assert-if-true =UploadedFileInterface $value */
    private static function isSuccessfulUpload(#[\SensitiveParameter] mixed $value): bool
    {
        return self::uploadErrorCode($value) === UPLOAD_ERR_OK;
    }

    /** Null identifies a value that is not a PSR-7 upload. */
    private static function uploadErrorCode(#[\SensitiveParameter] mixed $value): ?int
    {
        return $value instanceof UploadedFileInterface ? $value->getError() : null;
    }
}
