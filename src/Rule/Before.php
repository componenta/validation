<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Clock\Clock;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\DateReference;
use Componenta\Validation\Internal\DateValues;
use Componenta\Validation\RuleContext;
use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/** Compares instants using the current validation run's reference time. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Before implements RuleInterface
{
    public const string INVALID_DATE_MESSAGE_ID = 'validation.before.invalid_date';
    public const string NOT_BEFORE_MESSAGE_ID = 'validation.before.not_before';
    public const string NOT_BEFORE_OR_EQUAL_MESSAGE_ID = 'validation.before.not_before_or_equal';

    private readonly DateReference $reference;

    public string $name {
        get => 'before';
    }

    public function __construct(
        string|DateTimeInterface $date,
        private readonly bool $orEqual = false,
        private readonly int $graceMinutes = 0,
    ) {
        if ($graceMinutes < 0 || $graceMinutes > intdiv(PHP_INT_MAX, 60)) {
            throw new InvalidArgumentException('Invalid nonnegative grace window.');
        }
        $this->reference = new DateReference($date);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value, #[\SensitiveParameter] mixed $reference = null): bool
    {
        $now = (new Clock())->now();
        $valueDate = DateValues::parse($value, $now);
        $referenceDate = $reference === null ? $this->reference->configured($now) : DateValues::parse($reference, $now);
        return $valueDate !== null && $referenceDate !== null && $this->matches($valueDate, $referenceDate);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $now = $context->now;
        $date = DateValues::parse($field->value, $now);
        $reference = $this->reference->resolve($field, $context, $now);
        if ($date === null || $reference === null) {
            return new RuleFailure(new Violation($field->path, self::INVALID_DATE_MESSAGE_ID));
        }
        return $this->matches($date, $reference)
            ? true
            : new RuleFailure(new Violation(
                $field->path,
                $this->orEqual ? self::NOT_BEFORE_OR_EQUAL_MESSAGE_ID : self::NOT_BEFORE_MESSAGE_ID,
                ['date' => $this->reference->label],
            ));
    }

    private function matches(DateTimeImmutable $value, DateTimeImmutable $reference): bool
    {
        if ($this->graceMinutes > 0) {
            $reference = $reference->add(new DateInterval('PT' . $this->graceMinutes . 'M'));
        }
        return $this->orEqual ? $value <= $reference : $value < $reference;
    }

    public static function getMessages(): array
    {
        return [
            self::INVALID_DATE_MESSAGE_ID => 'The value must be a valid date.',
            self::NOT_BEFORE_MESSAGE_ID => 'The date must be before :date.',
            self::NOT_BEFORE_OR_EQUAL_MESSAGE_ID => 'The date must be before or equal to :date.',
        ];
    }
}
