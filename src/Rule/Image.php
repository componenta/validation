<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\UploadedImageMetadataReader;
use Componenta\Validation\RuleContext;

/** Recognized raster header, not a complete image integrity or security check. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Image implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.image';
    public string $name { get => 'image'; }

    public function __construct(private readonly ImageMetadataReaderInterface $reader = new NativeImageMetadataReader()) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return UploadedImageMetadataReader::inspect($value, $this->reader) !== null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The upload must have a recognized raster image header.'];
    }
}
