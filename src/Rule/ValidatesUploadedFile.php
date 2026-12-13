<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldValue;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The rule supplies NOT_UPLOADED_FILE_MESSAGE_ID and UPLOAD_ERROR_MESSAGE_ID.
 */
trait ValidatesUploadedFile
{
    use ChecksUploadedFile;

    /** @phpstan-assert-if-false =UploadedFileInterface $field->value */
    private static function uploadViolations(#[\SensitiveParameter] FieldValue $field): ?Violations
    {
        $error = self::uploadErrorCode($field->value);
        if ($error === null) {
            return new Violations(new Violation($field->path, self::NOT_UPLOADED_FILE_MESSAGE_ID, [
                'type' => get_debug_type($field->value),
            ]));
        }

        if ($error !== UPLOAD_ERR_OK) {
            return new Violations(new Violation($field->path, self::UPLOAD_ERROR_MESSAGE_ID, [
                'code' => $error,
            ]));
        }

        return null;
    }
}
