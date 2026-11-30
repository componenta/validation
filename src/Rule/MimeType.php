<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Detector\MimeType as DetectedMimeType;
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

    /** @param list<string> $allowed */
    public function __construct(
        private readonly MimeTypeDetectorInterface $detector,
        array $allowed,
    ) {
        if ($allowed === [] || !array_is_list($allowed)) {
            throw new \InvalidArgumentException('MIME allowlist must be a non-empty list.');
        }

        $types = [];
        foreach ($allowed as $type) {
            // Only concrete media types are valid in an exact allowlist.
            if (!is_string($type) || preg_match('~\A[A-Za-z0-9][A-Za-z0-9!#(?:[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}|\*)/(?:[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}|\*)^_.+-]{0,126}/[A-Za-z0-9][A-Za-z0-9!#(?:[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}|\*)/(?:[A-Za-z0-9][A-Za-z0-9!#$&^_.+-]{0,126}|\*)^_.+-]{0,126}\z~', $type) !== 1) {
                throw new \InvalidArgumentException('Invalid MIME type in allowlist.');
            }
            $types[] = strtolower($type);
        }
        $this->allowed = $types;
    }

    /** @var non-empty-list<string> */
    private readonly array $allowed;

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }

        $mimeType = $this->detect($value);

        return $mimeType !== null && in_array($mimeType, $this->allowed, true);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!$value instanceof UploadedFileInterface) {
            $violations[] = new Violation($path, self::NOT_UPLOADED_FILE_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);

            return new RuleFailure(...$violations);
        }

        if ($value->getError() !== UPLOAD_ERR_OK) {
            $violations[] = new Violation($path, self::UPLOAD_ERROR_MESSAGE_ID, [
                'code' => $value->getError(),
            ]);

            return new RuleFailure(...$violations);
        }

        $mimeType = $this->detect($value);
        if ($mimeType === null || !in_array($mimeType, $this->allowed, true)) {
            $violations[] = new Violation($path, self::INVALID_MIME_TYPE_MESSAGE_ID, [
                'allowed' => implode(', ', $this->allowed),
                'actual' => $mimeType ?? 'unknown',
            ]);

            return new RuleFailure(...$violations);
        }

        return true;
    }

    /** Normalize the concrete type from either detector result contract. */
    private function detect(UploadedFileInterface $file): ?string
    {
        $mime = $this->detector->detectMimeType($file->getStream());

        return $mime === null ? null : strtolower($mime instanceof DetectedMimeType ? $mime->value : $mime);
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
