<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Stdlib\Byte;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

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
    use ValidatesUploadedFile;

    private const string UPLOAD_ERROR_MESSAGE_ID = UploadedFile::UPLOAD_ERROR_MESSAGE_ID;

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
        if (!self::isSuccessfulUpload($value)) {
            return false;
        }

        $size = $value->getSize();

        return $size !== null && $size >= $this->min && $size <= $this->max;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $violations = self::uploadViolations($field);
        if ($violations !== null) {
            return $violations;
        }

        $size = $field->value->getSize();
        if ($size === null || $size < 0) {
            return new Violations(new Violation($field->path, self::UNKNOWN_SIZE_MESSAGE_ID));
        }

        if ($size > $this->max) {
            return new Violations(new Violation($field->path, self::TOO_LARGE_MESSAGE_ID, [
                'max' => self::formatSize($this->max),
                'actual' => self::formatSize($size),
            ]));
        }

        if ($size < $this->min) {
            return new Violations(new Violation($field->path, self::TOO_SMALL_MESSAGE_ID, [
                'min' => self::formatSize($this->min),
                'actual' => self::formatSize($size),
            ]));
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
}
