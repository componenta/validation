<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;

/** Client filename metadata only. Never use this rule to establish content safety or a storage path. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class FileExtension implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.file_extension';
    public string $name { get => 'file_extension'; }
    /** @var non-empty-array<string, true> */
    private readonly array $allowed;

    public function __construct(string $extension, string ...$extensions)
    {
        $allowed = [];
        foreach ([$extension, ...$extensions] as $suffix) {
            if (preg_match('/\A[A-Za-z0-9]+\z/', $suffix) !== 1) {
                throw new InvalidArgumentException('File extensions must be non-empty ASCII alphanumeric strings without a dot.');
            }
            $allowed[strtolower($suffix)] = true;
        }
        $this->allowed = $allowed;
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!$value instanceof UploadedFileInterface || $value->getError() !== UPLOAD_ERR_OK) {
            return false;
        }
        $name = $value->getClientFilename();
        if ($name === null || preg_match('~[\x00-\x1F\x7F/\\\\]~', $name) !== 0) {
            return false;
        }
        $dot = strrpos($name, '.');
        return $dot !== false && $dot > 0
            && isset($this->allowed[strtolower(substr($name, $dot + 1))]);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The client filename must have an allowed extension.'];
    }
}
