<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Alpha;
use Componenta\Validation\Rule\AlphaDash;
use Componenta\Validation\Rule\AlphaNumeric;
use Componenta\Validation\Rule\DateFormat;
use Componenta\Validation\Rule\DateRange;
use Componenta\Validation\Rule\FileSize;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\LessThan;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Uuid;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class RuleBoundaryTest extends TestCase
{
    #[DataProvider('wholeStringRules')]
    public function testValidatesTheWholeStringIncludingItsFinalCharacter(RuleInterface $rule, string $value): void
    {
        self::assertTrue(RuleHarness::validate($rule, $value));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, $value . "\n"));
    }

    public static function wholeStringRules(): iterable
    {
        yield 'Unicode letters' => [new Alpha(), 'Pérez'];
        yield 'ASCII letters' => [new Alpha(ascii: true), 'Adams'];
        yield 'letters and numbers' => [new AlphaNumeric(), 'Pérez2'];
        yield 'letters and dashes' => [new AlphaDash(), 'Pérez-2'];
        yield 'UUID' => [new Uuid(), '550e8400-e29b-41d4-a716-446655440000'];
    }

    public function testNumericRangeDistinguishesAdjacentIntegersAtThePlatformLimit(): void
    {
        $limit = PHP_INT_MAX - 1;
        $rule = new Range(max: $limit);

        self::assertTrue($rule($limit));
        self::assertFalse($rule(PHP_INT_MAX));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, PHP_INT_MAX));
    }

    public function testNanCannotSatisfyARange(): void
    {
        $rule = new Range(min: 0, max: 10);

        self::assertFalse($rule(NAN));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, NAN));
    }

    public function testFieldComparisonKeepsIntegerPrecision(): void
    {
        $larger = new GreaterThan('limit');
        $smaller = new LessThan('limit');

        self::assertTrue($larger(PHP_INT_MAX, PHP_INT_MAX - 1));
        self::assertTrue($smaller(PHP_INT_MAX - 1, PHP_INT_MAX));
        self::assertTrue(RuleHarness::validate($larger, PHP_INT_MAX, data: ['limit' => PHP_INT_MAX - 1]));
        self::assertTrue(RuleHarness::validate($smaller, PHP_INT_MAX - 1, data: ['limit' => PHP_INT_MAX]));
    }

    public function testDateRangeAcceptsUnixTimestamps(): void
    {
        $rule = new DateRange(min: '2025-01-01T00:00:00Z', max: 1735776000);

        self::assertTrue(RuleHarness::validate($rule, 1735689601));
        self::assertFalse($rule(1735776001));
    }

    #[DataProvider('invalidBounds')]
    public function testInvalidRangeBoundsAreRejected(string $bound, bool $declarative): void
    {
        $this->expectException(InvalidArgumentException::class);
        if ($declarative) {
            (new RuleFactory())->createRule('max(' . json_encode($bound, JSON_THROW_ON_ERROR) . ')');
        } else {
            new DateRange(min: '2025-01-01', max: $bound);
        }
    }

    public static function invalidBounds(): iterable
    {
        yield 'invalid declarative bound' => ['invalid-number', true];
        yield 'invalid date bound' => ['invalid-date', false];
    }

    public function testDateFormatReportsInvalidInputContainingANullByte(): void
    {
        $rule = new DateFormat('Y-m-d');
        $value = "2025-01-01\0";

        self::assertTrue($rule('2025-01-01'));
        self::assertFalse($rule($value));
        self::assertInstanceOf(Violations::class, RuleHarness::validate($rule, $value));
    }

    public function testUnknownFileSizeIsDifferentFromAnEmptyUpload(): void
    {
        $rule = new FileSize(max: 1024);
        $unknown = $this->createStub(UploadedFileInterface::class);
        $unknown->method('getSize')->willReturn(null);
        $empty = $this->createStub(UploadedFileInterface::class);
        $empty->method('getSize')->willReturn(0);

        self::assertTrue($rule($empty));
        self::assertFalse($rule($unknown));
        $errors = RuleHarness::validate($rule, $unknown, 'upload');
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(['upload' => ['The file size could not be determined.']], RuleHarness::messages($errors));
    }
}
