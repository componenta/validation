<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\After;
use Componenta\Validation\Rule\Before;
use Componenta\Validation\Rule\Date;
use Componenta\Validation\Rule\DateFormat;
use Componenta\Validation\Rule\DateRange;
use Componenta\Validation\Rule\DateTime;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Time;
use Componenta\Validation\Rule\Timezone;
use Componenta\Validation\Validator;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class DateRuleContractTest extends TestCase
{
    private function fixedClock(): ClockInterface
    {
        return new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2030-01-02T13:14:15.123456', new DateTimeZone('Europe/Stockholm'));
            }
        };
    }

    #[DataProvider('invalidDates')]
    public function testInvalidDatesNeverNormalizeIntoSuccess(string $value): void
    {
        $validator = new Validator(['value' => new Date()], clock: $this->fixedClock());
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => $value]));
    }

    public static function invalidDates(): iterable
    {
        foreach (['2024-02-30 12:00:00', '2025-02-29', '2026-03-29T02:30:00', '2026-10-25T02:30:00', "2024-01-01\0", '2024-01-01 tomorrow', '1e3', ''] as $value) {
            yield [$value];
        }
    }

    public function testRelativeDateBoundsUseTheRunClock(): void
    {
        $validator = new Validator(['value' => new After('today'), 'end' => new Before('tomorrow')], clock: $this->fixedClock());
        self::assertTrue($validator->validate(['value' => '2030-01-02T00:00:00.000001+01:00', 'end' => '2030-01-02T23:59:59.999999+01:00']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => '2030-01-02', 'end' => '2030-01-03']));
        self::assertTrue((new Validator(['value' => new Date()], clock: $this->fixedClock()))->validate(['value' => 'tomorrow']));
        self::assertFalse((new Date(allowRelative: false))('tomorrow'));
    }

    public function testCrossFieldComparisonRetainsMicrosecondsAndRejectsMixedTypes(): void
    {
        $validator = new Validator(['end' => new GreaterThan('start')], clock: $this->fixedClock());
        self::assertTrue($validator->validate(['start' => '2024-01-01T00:00:00.123456Z', 'end' => '2024-01-01T00:00:00.123457Z']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['start' => '2024-01-01T00:00:00.123457Z', 'end' => '2024-01-01T00:00:00.123456Z']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['start' => '2024-01-01', 'end' => 2000000000]));
        $validator = new Validator(['end' => new After('field:start', graceMinutes: 2)], clock: $this->fixedClock());
        self::assertTrue($validator->validate(['start' => '2030-01-02T13:15:00Z', 'end' => '2030-01-02T13:14:00Z']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['start' => '2030-01-02T13:15:00Z', 'end' => '2030-01-02T13:12:59Z']));
    }

    public function testDateRangeIsSeparateFromNumericRangeAndOwnsBounds(): void
    {
        $min = new DateTimeImmutable('2024-01-01T00:00:00.000001Z');
        $rule = new DateRange($min, '2024-01-01T00:00:00.000003Z');
        $min->__construct('2030-01-01');
        self::assertTrue($rule('2024-01-01T00:00:00.000001Z'));
        self::assertFalse($rule('2024-01-01T00:00:00Z'));
        self::assertTrue($rule('2024-01-01T00:00:00.000003Z'));
        self::assertFalse($rule('2024-01-01T00:00:00.000004Z'));
        self::assertFalse($rule('tomorrow'));
        self::assertTrue((new RuleFactory())->createRule('date_range("2024-01-01","2024-02-01")')('2024-01-15'));
        $this->expectException(InvalidArgumentException::class);
        new Range(min: '2024-01-01');
    }

    public function testFormattedDateChecksUseTheRunTimezone(): void
    {
        $validator = new Validator(['value' => new DateFormat('Y-m-d H:i')], clock: $this->fixedClock());
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => '2026-03-29 02:30']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => '2026-10-25 02:30']));
        self::assertTrue($validator->validate(['value' => '2026-10-25 03:30']));
        $this->expectException(InvalidArgumentException::class);
        new DateFormat('!Y-m-d');
    }

    public function testNewTemporalRulesHaveDistinctSemantics(): void
    {
        $datetime = new DateTime();
        self::assertTrue($datetime('2024-02-29T12:00:00Z'));
        self::assertFalse($datetime('2024-02-29'));
        self::assertFalse($datetime('tomorrow'));
        self::assertTrue($datetime(0));
        $time = new Time();
        self::assertTrue($time('23:59:59.123456'));
        self::assertTrue($time('00:00'));
        foreach (['24:00', '12:60', '12:00:60', '1:00', '12:00Z', '12:00:00.1234567'] as $invalid) {
            self::assertFalse($time($invalid));
        }
        $timezone = new Timezone();
        self::assertTrue($timezone('Europe/Stockholm'));
        self::assertTrue($timezone('UTC'));
        self::assertFalse($timezone('+02:00'));
        self::assertFalse($timezone('invalid/zone'));
    }

    public function testLocalizedEqualityMessagesAreNotComposedFromEnglishFragments(): void
    {
        $validator = new Validator(['value' => new GreaterThan('other', orEqual: true)], formatter: new MessageFormatter(Dictionary::fromDefaults(['ru_RU'])), locale: 'ru_RU');
        $errors = $validator->validate(['value' => 1, 'other' => 2]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertSame(['value' => 'Значение должно быть больше или равно other.'], $errors->toArray());
    }
}
