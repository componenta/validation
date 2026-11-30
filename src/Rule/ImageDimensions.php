<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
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

    public function __construct(
        private readonly ?int $minWidth = null,
        private readonly ?int $maxWidth = null,
        private readonly ?int $minHeight = null,
        private readonly ?int $maxHeight = null,
    ) {
        if ($minWidth === null && $maxWidth === null && $minHeight === null && $maxHeight === null) {
            throw new InvalidArgumentException('Image dimension constraints must not be empty.');
        }
        foreach ([$minWidth, $maxWidth, $minHeight, $maxHeight] as $bound) {
            if ($bound !== null && $bound < 1) {
                throw new InvalidArgumentException('Image dimension bounds must be positive.');
            }
        }
        if (($minWidth !== null && $maxWidth !== null && $minWidth > $maxWidth)
            || ($minHeight !== null && $maxHeight !== null && $minHeight > $maxHeight)
        ) {
            throw new InvalidArgumentException('Image dimension bounds must be ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $metadata = UploadedImageMetadataReader::inspect($value);
        return $metadata !== null
            && ($this->minWidth === null || $metadata->width >= $this->minWidth)
            && ($this->maxWidth === null || $metadata->width <= $this->maxWidth)
            && ($this->minHeight === null || $metadata->height >= $this->minHeight)
            && ($this->maxHeight === null || $metadata->height <= $this->maxHeight);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return $this($field->value) ? true : new RuleFailure(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The encoded image dimensions are invalid or outside the allowed bounds.'];
    }
}
