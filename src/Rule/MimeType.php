<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Mime\MimeType as DetectedMimeType;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use Psr\Http\Message\UploadedFileInterface;

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class MimeType implements RuleInterface
{
    public const string NOT_UPLOADED_FILE_MESSAGE_ID = 'validation.mime_type.not_uploaded_file';
    public const string UPLOAD_ERROR_MESSAGE_ID = 'validation.mime_type.upload_error';
    public const string INVALID_MIME_TYPE_MESSAGE_ID = 'validation.mime_type.invalid';

    public string $name {
        get => 'mime_type';
    }

    /** @param list<string|DetectedMimeType> $allowed Exact, parameter-free media types. */
    public function __construct(
        private readonly MimeTypeDetectorInterface $detector,
        array $allowed,
    ) {
        if ($allowed === [] || !array_is_list($allowed)) {
            throw new \InvalidArgumentException('MIME allowlist must be a non-empty list.');
        }

        $types = [];
        foreach ($allowed as $type) {
            // The normalization API intentionally accepts parameters. An
            // allowlist accepts only bare concrete type/subtype values.
            if ($type instanceof DetectedMimeType) {
                if (!$type->parameters->isEmpty()) {
                    throw new \InvalidArgumentException('Invalid MIME type in allowlist.');
                }
                $types[] = $type->value;
                continue;
            }
            if (!is_string($type) || DetectedMimeType::tryNormalize($type) !== strtolower($type)) {
                throw new \InvalidArgumentException('Invalid MIME type in allowlist.');
            }
            $types[] = strtolower($type);
        }
        $this->allowed = array_fill_keys($types, true);
        $this->allowedLabel = implode(', ', $types);
    }

    /** @var array<string, true> */
    private readonly array $allowed;
    private readonly string $allowedLabel;

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }

        $mimeType = $this->detect($value);

        return $mimeType !== null && isset($this->allowed[$mimeType]);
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

        $mimeType = $this->detect($value);
        if ($mimeType === null || !isset($this->allowed[$mimeType])) {
            $violations[] = new Violation($path, self::INVALID_MIME_TYPE_MESSAGE_ID, [
                'allowed' => $this->allowedLabel,
                'actual' => $mimeType ?? 'unknown',
            ]);

            return new Violations(...$violations);
        }

        return true;
    }

    /** Return the normalized concrete MIME type, without parameters. */
    private function detect(UploadedFileInterface $file): ?string
    {
        return $this->detector->detectMimeType($file->getStream())?->value;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_UPLOADED_FILE_MESSAGE_ID => 'The value must be an uploaded file, :type given.',
            self::UPLOAD_ERROR_MESSAGE_ID => 'MIME type cannot be checked because upload failed with error code :code.',
            self::INVALID_MIME_TYPE_MESSAGE_ID => 'File type :actual is not allowed. Allowed types: :allowed.',
        ];
    }
}
