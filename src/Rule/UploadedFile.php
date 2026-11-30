<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use Psr\Http\Message\UploadedFileInterface;

/**
 * UploadedFile rule: value must be a valid uploaded file with no errors.
 *
 * Validates that the value is an instance of UploadedFileInterface
 * and has UPLOAD_ERR_OK status.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class UploadedFile implements RuleInterface
{
    public const string NOT_UPLOADED_FILE_MESSAGE_ID = 'validation.uploaded_file.not_uploaded_file';
    public const string UPLOAD_ERROR_MESSAGE_ID = 'validation.uploaded_file.upload_error';

    public string $name {
        get => 'uploaded_file';
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $value instanceof UploadedFileInterface
            && $value->getError() === UPLOAD_ERR_OK;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!$value instanceof UploadedFileInterface) {
            $violations[] = new Violation($path, self::NOT_UPLOADED_FILE_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);

            return new Violations(...$violations);
        }

        if ($value->getError() !== UPLOAD_ERR_OK) {
            $violations[] = new Violation($path, self::UPLOAD_ERROR_MESSAGE_ID, [
                'code' => $value->getError(),
            ]);

            return new Violations(...$violations);
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_UPLOADED_FILE_MESSAGE_ID => 'The value must be an uploaded file, :type given.',
            self::UPLOAD_ERROR_MESSAGE_ID => 'File upload failed with error code :code.',
        ];
    }
}
