<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\UploadedImageMetadataReader;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** Exact encoded width:height ratio, reduced with integer arithmetic to avoid overflow. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class AspectRatio implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.aspect_ratio';
    public string $name { get => 'aspect_ratio'; }
    private readonly int $width;
    private readonly int $height;

    public function __construct(int $width, int $height)
    {
        if ($width < 1 || $height < 1) {
            throw new InvalidArgumentException('Aspect ratio terms must be positive.');
        }
        $gcd = self::gcd($width, $height);
        $this->width = intdiv($width, $gcd);
        $this->height = intdiv($height, $gcd);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        $metadata = UploadedImageMetadataReader::inspect($value);
        if ($metadata === null) {
            return false;
        }
        $gcd = self::gcd($metadata->width, $metadata->height);
        return intdiv($metadata->width, $gcd) === $this->width
            && intdiv($metadata->height, $gcd) === $this->height;
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        return $a;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        return $this($field->value) ? true : new RuleFailure(new Violation($field->path, self::MESSAGE_ID));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'The encoded image must have the required aspect ratio.'];
    }
}
