<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Image\Metadata\NativeImageMetadataReader;
use Componenta\Image\Metadata\Dimensions;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\UploadedImageMetadataReader;
use Componenta\Validation\RuleContext;

/** Exact encoded width:height ratio, without floating-point rounding or overflow. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class AspectRatio implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.aspect_ratio';
    public string $name { get => 'aspect_ratio'; }
    private readonly Dimensions $ratio;

    public function __construct(
        int $width,
        int $height,
        private readonly ImageMetadataReaderInterface $reader = new NativeImageMetadataReader(),
    ) {
        $this->ratio = new Dimensions($width, $height);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $metadata = UploadedImageMetadataReader::inspect($value, $this->reader);

        return $metadata !== null && $metadata->dimensions->hasSameAspectRatio($this->ratio);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The encoded image must have the required aspect ratio.'];
    }
}
