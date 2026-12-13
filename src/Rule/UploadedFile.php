<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/**
 * UploadedFile rule: value must be a valid uploaded file with no errors.
 *
 * Validates that the value is an instance of UploadedFileInterface
 * and has UPLOAD_ERR_OK status.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class UploadedFile implements RuleInterface
{
    use ValidatesUploadedFile;

    public const string NOT_UPLOADED_FILE_MESSAGE_ID = 'validation.uploaded_file.not_uploaded_file';
    public const string UPLOAD_ERROR_MESSAGE_ID = 'validation.uploaded_file.upload_error';

    public string $name {
        get => 'uploaded_file';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return self::isSuccessfulUpload($value);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return self::uploadViolations($field) ?? true;
    }
}
