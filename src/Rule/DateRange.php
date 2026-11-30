<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\DateValues;
use Componenta\Validation\RuleContext;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** Inclusive absolute date/time range with a configured timezone for local strings. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class DateRange implements RuleInterface
{
    public const string INVALID_DATE_MESSAGE_ID = 'validation.range.invalid_date';

    private readonly ?DateTimeImmutable $min;
    private readonly ?DateTimeImmutable $max;
    private readonly DateTimeZone $timezone;

    public string $name {
        get => 'date_range';
    }

    public function __construct(
        string|int|DateTimeInterface|null $min = null,
        string|int|DateTimeInterface|null $max = null,
        string $timezone = 'UTC',
    ) {
        $this->timezone = new DateTimeZone($timezone);
        $this->min = $min === null ? null : DateValues::absolute($min, $this->timezone);
        $this->max = $max === null ? null : DateValues::absolute($max, $this->timezone);
        if (($min === null && $max === null)
            || ($min !== null && $this->min === null)
            || ($max !== null && $this->max === null)
            || ($this->min !== null && $this->max !== null && $this->min > $this->max)) {
            throw new InvalidArgumentException('Absolute date range bounds must be valid and ordered.');
        }
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return $this->failure($value) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $id = $this->failure($field->value);
        return $id === null ? true : new Violations(new Violation($field->path, $id, match ($id) {
            self::INVALID_DATE_MESSAGE_ID => [],
            Range::TOO_SMALL_MESSAGE_ID => ['min' => $this->min->format('Y-m-d H:i:s.uP')],
            Range::TOO_LARGE_MESSAGE_ID => ['max' => $this->max->format('Y-m-d H:i:s.uP')],
            default => ['min' => $this->min->format('Y-m-d H:i:s.uP'), 'max' => $this->max->format('Y-m-d H:i:s.uP')],
        }));
    }

    private function failure(#[\SensitiveParameter] mixed $value): ?string
    {
        $date = DateValues::absolute($value, $this->timezone);
        if ($date === null) {
            return self::INVALID_DATE_MESSAGE_ID;
        }
        $small = $this->min !== null && $date < $this->min;
        $large = $this->max !== null && $date > $this->max;
        if (!$small && !$large) {
            return null;
        }
        return $this->min !== null && $this->max !== null ? Range::OUT_OF_RANGE_MESSAGE_ID
            : ($small ? Range::TOO_SMALL_MESSAGE_ID : Range::TOO_LARGE_MESSAGE_ID);
    }

    public static function getMessages(): array
    {
        return [self::INVALID_DATE_MESSAGE_ID => 'The value must be a valid date.'] + array_intersect_key(
            Range::getMessages(),
            array_fill_keys([Range::TOO_SMALL_MESSAGE_ID, Range::TOO_LARGE_MESSAGE_ID, Range::OUT_OF_RANGE_MESSAGE_ID], true),
        );
    }
}
