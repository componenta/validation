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
    use ValidatesUploadedFile;

    public const string NOT_UPLOADED_FILE_MESSAGE_ID = 'validation.mime_type.not_uploaded_file';
    public const string UPLOAD_ERROR_MESSAGE_ID = 'validation.mime_type.upload_error';
    public const string INVALID_MIME_TYPE_MESSAGE_ID = 'validation.mime_type.invalid';

    public string $name {
        get => 'mime_type';
    }

    /** @param array<array-key, mixed> $allowed Exact, parameter-free media types, checked at construction. */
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
        if (!self::isSuccessfulUpload($value)) {
            return false;
        }

        $mimeType = $this->detect($value);

        return $mimeType !== null && isset($this->allowed[$mimeType]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $violations = self::uploadViolations($field);
        if ($violations !== null) {
            return $violations;
        }

        $mimeType = $this->detect($field->value);
        if ($mimeType === null || !isset($this->allowed[$mimeType])) {
            return new Violations(new Violation($field->path, self::INVALID_MIME_TYPE_MESSAGE_ID, [
                'allowed' => $this->allowedLabel,
                'actual' => $mimeType ?? 'unknown',
            ]));
        }

        return true;
    }

    /** Return the normalized concrete MIME type, without parameters. */
    private function detect(#[\SensitiveParameter] UploadedFileInterface $file): ?string
    {
        return $this->detector->detectMimeType($file->getStream())?->value;
    }
}
