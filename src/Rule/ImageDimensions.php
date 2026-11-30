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
use InvalidArgumentException;

/** Inclusive encoded pixel dimensions. No pixel decoding or orientation transformation. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ImageDimensions implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.image_dimensions';
    public string $name { get => 'image_dimensions'; }

    private readonly Dimensions $minimum;
    private readonly Dimensions $maximum;

    public function __construct(
        ?int $minWidth = null,
        ?int $maxWidth = null,
        ?int $minHeight = null,
        ?int $maxHeight = null,
        private readonly ?int $maxPixels = null,
        private readonly ImageMetadataReaderInterface $reader = new NativeImageMetadataReader(),
    ) {
        if ($minWidth === null && $maxWidth === null && $minHeight === null && $maxHeight === null && $maxPixels === null) {
            throw new InvalidArgumentException('Image dimension constraints must not be empty.');
        }
        foreach ([$minWidth, $maxWidth, $minHeight, $maxHeight, $maxPixels] as $bound) {
            if ($bound !== null && $bound < 1) {
                throw new InvalidArgumentException('Image dimension bounds must be positive.');
            }
        }
        if (($minWidth !== null && $maxWidth !== null && $minWidth > $maxWidth)
            || ($minHeight !== null && $maxHeight !== null && $minHeight > $maxHeight)
        ) {
            throw new InvalidArgumentException('Image dimension bounds must be ordered.');
        }
        $this->minimum = new Dimensions($minWidth ?? 1, $minHeight ?? 1);
        $this->maximum = new Dimensions($maxWidth ?? PHP_INT_MAX, $maxHeight ?? PHP_INT_MAX);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $metadata = UploadedImageMetadataReader::inspect($value, $this->reader);
        return $metadata !== null
            && $metadata->dimensions->contains($this->minimum)
            && $metadata->dimensions->fitsWithin($this->maximum)
            && ($this->maxPixels === null || !$metadata->dimensions->exceedsPixelCount($this->maxPixels));
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The encoded image dimensions are invalid or outside the allowed bounds.'];
    }
}
