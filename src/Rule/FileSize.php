<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Stdlib\Byte;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use Psr\Http\Message\UploadedFileInterface;

/**
 * FileSize rule: uploaded file size must be within bounds.
 *
 * Examples:
 *   new FileSize(max: 2 * 1024 * 1024)             // max 2 MiB
 *   new FileSize(max: 5242880, min: 1024)           // 1 KiB - 5 MiB
 *   FileSize::parseSize('2 MiB')                      // 2097152
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class FileSize implements RuleInterface
{
    public const string NOT_UPLOADED_FILE_MESSAGE_ID = 'validation.file_size.not_uploaded_file';
    public const string UNKNOWN_SIZE_MESSAGE_ID = 'validation.file_size.unknown_size';
    public const string TOO_LARGE_MESSAGE_ID = 'validation.file_size.too_large';
    public const string TOO_SMALL_MESSAGE_ID = 'validation.file_size.too_small';

    public string $name {
        get => 'file_size';
    }

    /**
     * @param int $max Maximum file size in bytes
     * @param int $min Minimum file size in bytes
     */
    public function __construct(
        private readonly int $max,
        private readonly int $min = 0,
    ) {
        if ($min < 0 || $max < $min) {
            throw new \InvalidArgumentException('File size bounds must be nonnegative and ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }

        $size = $value->getSize();

        return $size !== null && $size >= $this->min && $size <= $this->max;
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

        $error = $value->getError();
        if ($error !== UPLOAD_ERR_OK) {
            return new Violations(new Violation($path, UploadedFile::UPLOAD_ERROR_MESSAGE_ID, ['code' => $error]));
        }

        $size = $value->getSize();

        if ($size === null || $size < 0) {
            $violations[] = new Violation($path, self::UNKNOWN_SIZE_MESSAGE_ID);

            return new Violations(...$violations);
        }

        if ($size > $this->max) {
            $violations[] = new Violation($path, self::TOO_LARGE_MESSAGE_ID, [
                'max' => self::formatSize($this->max),
                'actual' => self::formatSize($size),
            ]);

            return new Violations(...$violations);
        }

        if ($size < $this->min) {
            $violations[] = new Violation($path, self::TOO_SMALL_MESSAGE_ID, [
                'min' => self::formatSize($this->min),
                'actual' => self::formatSize($size),
            ]);

            return new Violations(...$violations);
        }

        return true;
    }

    /** Convert a nonnegative whole byte count or an explicit SI/IEC size. */
    public static function parseSize(int|string $size): int
    {
        return Byte::parseWholeBytes($size);
    }

    /** Format using Byte's IEC display policy. */
    public static function formatSize(int $bytes): string
    {
        return Byte::humanize($bytes);
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_UPLOADED_FILE_MESSAGE_ID => 'The value must be an uploaded file, :type given.',
            self::UNKNOWN_SIZE_MESSAGE_ID => 'The file size could not be determined.',
            self::TOO_LARGE_MESSAGE_ID => 'File size must not exceed :max, :actual given.',
            self::TOO_SMALL_MESSAGE_ID => 'File size must be at least :min, :actual given.',
        ];
    }
}
