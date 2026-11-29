<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\After;
use Componenta\Validation\Rule\Before;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateGraceOverflowContractTest extends TestCase
{
    #[DataProvider('boundaryCases')]
    public function testGraceComparesElapsedSecondsWithoutTimestampWrap(RuleInterface $rule, DateTimeImmutable $value, bool $accepted): void
    {
        self::assertSame($accepted, $rule($value));
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('date'), $value), new RuleContext());
        if ($accepted) {
            self::assertTrue($result);
        } else {
            self::assertInstanceOf(RuleFailure::class, $result);
            self::assertCount(1, $result->violations);
            self::assertSame('date', $result->violations[0]->path->value);
        }
    }

    public static function boundaryCases(): iterable
    {
        $min = DateTimeImmutable::createFromTimestamp(PHP_INT_MIN);
        $max = DateTimeImmutable::createFromTimestamp(PHP_INT_MAX);
        yield 'upper overflow before' => [new Before($max, graceMinutes: 1), $max, true];
        yield 'lower overflow after' => [new After($min, graceMinutes: 1), $min, true];
        yield 'strict upper equality without grace' => [new Before($max), $max, false];
        yield 'strict lower equality without grace' => [new After($min), $min, false];
        yield 'upper bound not overflowing' => [new Before(DateTimeImmutable::createFromTimestamp(PHP_INT_MAX - 60), graceMinutes: 1), $max, false];
        yield 'lower bound not overflowing' => [new After(DateTimeImmutable::createFromTimestamp(PHP_INT_MIN + 60), graceMinutes: 1), $min, false];

        $minutes = intdiv(PHP_INT_MAX, 60);
        $seconds = $minutes * 60;
        $epoch = DateTimeImmutable::createFromTimestamp(0);
        $positive = DateTimeImmutable::createFromTimestamp($seconds);
        $negative = DateTimeImmutable::createFromTimestamp(-$seconds);
        yield 'huge grace strict before boundary' => [new Before($epoch, graceMinutes: $minutes), $positive, false];
        yield 'huge grace inclusive before boundary' => [new Before($epoch, orEqual: true, graceMinutes: $minutes), $positive, true];
        yield 'huge grace strict after boundary' => [new After($epoch, graceMinutes: $minutes), $negative, false];
        yield 'huge grace inclusive after boundary' => [new After($epoch, orEqual: true, graceMinutes: $minutes), $negative, true];

        $reference = new DateTimeImmutable('2026-11-29T10:00:00.123456+02:00');
        yield 'one microsecond before upper bound' => [new Before($reference, graceMinutes: 1), new DateTimeImmutable('2026-11-29T08:01:00.123455Z'), true];
        yield 'exact upper boundary' => [new Before($reference, graceMinutes: 1), new DateTimeImmutable('2026-11-29T08:01:00.123456Z'), false];
        yield 'one microsecond after lower bound' => [new After($reference, graceMinutes: 1), new DateTimeImmutable('2026-11-29T07:59:00.123457Z'), true];
        yield 'exact lower boundary' => [new After($reference, graceMinutes: 1), new DateTimeImmutable('2026-11-29T07:59:00.123456Z'), false];
    }
}
