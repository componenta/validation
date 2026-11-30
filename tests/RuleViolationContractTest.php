<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\After;
use Componenta\Validation\Rule\Before;
use Componenta\Validation\Rule\Count;
use Componenta\Validation\Rule\FileSize;
use Componenta\Validation\Rule\IsBoolean;
use Componenta\Validation\Rule\Length;
use Componenta\Validation\Rule\Negative;
use Componenta\Validation\Rule\Positive;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class RuleViolationContractTest extends TestCase
{
    #[DataProvider('bounds')]
    public function testBoundsAndFailureMetadataAgree(RuleInterface $rule, mixed $value, ?string $id, array $parameters = []): void
    {
        self::assertSame($id === null, $rule($value));
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('items.0.value'), $value), new RuleContext());
        if ($id === null) {
            self::assertTrue($result);
            return;
        }
        $this->assertFailure($result, $id, $parameters);
    }

    public static function bounds(): iterable
    {
        yield 'unicode minimum' => [new Length(min: 2), 'é', 'validation.length.too_short', ['min' => 2, 'actual' => 1]];
        yield 'unicode inclusive minimum' => [new Length(min: 2), 'é中', null];
        yield 'emoji codepoint' => [new Length(exact: 1), '😀', null];
        yield 'combining character is a separate codepoint' => [new Length(exact: 1), "e\u{0301}", 'validation.length.exact', ['expected' => 1, 'actual' => 2]];
        yield 'maximum length' => [new Length(max: 1), 'abc', 'validation.length.too_long', ['max' => 1, 'actual' => 3]];
        yield 'inclusive maximum length' => [new Length(max: 1), 'a', null];
        yield 'empty length' => [new Length(exact: 0), '', null];
        yield 'length both bounds low' => [new Length(2, 4), 'a', 'validation.length.out_of_range', ['min' => 2, 'max' => 4, 'actual' => 1]];
        yield 'length both bounds high' => [new Length(2, 4), 'abcde', 'validation.length.out_of_range', ['min' => 2, 'max' => 4, 'actual' => 5]];
        yield 'length both bounds valid' => [new Length(2, 4), 'abc', null];
        yield 'equal length bounds reject shorter' => [new Length(2, 2), 'é', 'validation.length.exact', ['expected' => 2, 'actual' => 1]];
        yield 'equal length bounds reject longer' => [new Length(2, 2), 'é😀中', 'validation.length.exact', ['expected' => 2, 'actual' => 3]];
        yield 'equal length bounds accept two code points' => [new Length(2, 2), "e\u{0301}", null];
        yield 'zero maximum accepts empty string' => [new Length(max: 0), '', null];
        yield 'zero maximum rejects embedded null' => [new Length(max: 0), "\0", 'validation.length.too_long', ['max' => 0, 'actual' => 1]];
        yield 'zero minimum accepts zero character' => [new Length(min: 0), '0', null];
        yield 'zero minimum does not accept boolean' => [new Length(min: 0), false, 'validation.length.not_string', ['type' => 'bool']];
        yield 'length null is not empty string' => [new Length(exact: 0), null, 'validation.length.not_string', ['type' => 'null']];
        yield 'length invalid UTF8 at zero minimum' => [new Length(min: 0), "\xC0\x80", 'validation.length.invalid_encoding'];
        yield 'length nonstring' => [new Length(min: 1), 123, 'validation.length.not_string', ['type' => 'int']];
        yield 'length invalid UTF8' => [new Length(max: 10), "\xff", 'validation.length.invalid_encoding'];
        yield 'count minimum' => [new Count(min: 2), ['x'], 'validation.count.too_few', ['min' => 2, 'actual' => 1]];
        yield 'count maximum' => [new Count(max: 2), [0, 1, 2], 'validation.count.too_many', ['max' => 2, 'actual' => 3]];
        yield 'count exact' => [new Count(exact: 2), [null], 'validation.count.exact', ['expected' => 2, 'actual' => 1]];
        yield 'count both bounds low' => [new Count(2, 4), [1], 'validation.count.out_of_range', ['min' => 2, 'max' => 4, 'actual' => 1]];
        yield 'count both bounds high' => [new Count(2, 4), [1, 2, 3, 4, 5], 'validation.count.out_of_range', ['min' => 2, 'max' => 4, 'actual' => 5]];
        yield 'count inclusive minimum' => [new Count(2, 4), ['a' => 1, 'b' => null], null];
        yield 'count inclusive maximum' => [new Count(2, 4), [1, 2, 3, 4], null];
        yield 'count Countable' => [new Count(exact: 2), new \ArrayObject(['a', 'b']), null];
        yield 'count empty' => [new Count(exact: 0), [], null];
        yield 'count equal bounds reject larger' => [new Count(2, 2), [1, 2, 3], 'validation.count.exact', ['expected' => 2, 'actual' => 3]];
        yield 'count equal bounds reject smaller' => [new Count(2, 2), [1], 'validation.count.exact', ['expected' => 2, 'actual' => 1]];
        yield 'count zero minimum' => [new Count(min: 0), [], null];
        yield 'count zero maximum rejects one null element' => [new Count(max: 0), [null], 'validation.count.too_many', ['max' => 0, 'actual' => 1]];
        yield 'count null is not empty collection' => [new Count(exact: 0), null, 'validation.count.not_countable', ['type' => 'null']];
        yield 'count noncountable' => [new Count(min: 1), '123', 'validation.count.not_countable', ['type' => 'string']];
        yield 'range exact decimal lower' => [new Range(min: '9007199254740993'), '9007199254740992', 'validation.range.too_small', ['min' => '9007199254740993']];
        yield 'range inclusive decimal lower' => [new Range(min: '9007199254740993'), '9007199254740993', null];
        yield 'range decimal upper' => [new Range(max: '0.10000000000000000001'), '0.10000000000000000002', 'validation.range.too_large', ['max' => '0.10000000000000000001']];
        yield 'range inclusive decimal upper' => [new Range(max: '0.10000000000000000001'), '0.10000000000000000001', null];
        yield 'range both low' => [new Range(1, 2), 0, 'validation.range.out_of_range', ['min' => 1, 'max' => 2]];
        yield 'range both high' => [new Range(1, 2), 3, 'validation.range.out_of_range', ['min' => 1, 'max' => 2]];
        yield 'range both valid' => [new Range(1, 2), '1.5', null];
        yield 'range nonnumeric' => [new Range(1, 2), true, 'validation.range.not_numeric', ['type' => 'bool']];
        yield 'positive signed zero denied' => [new Positive(), '-0.0', 'validation.positive.not_positive', ['allow_zero' => 'no']];
        yield 'positive zero allowed' => [new Positive(true), 0, null];
        yield 'positive negative denied even with zero allowed' => [new Positive(true), '-0.0001', 'validation.positive.not_positive', ['allow_zero' => 'yes']];
        yield 'positive tiny exact decimal' => [new Positive(), '1e-1000', null];
        yield 'positive NaN' => [new Positive(), NAN, 'validation.positive.not_numeric', ['type' => 'float']];
        yield 'negative zero denied' => [new Negative(), 0, 'validation.negative.not_negative', ['allow_zero' => 'no']];
        yield 'negative zero allowed' => [new Negative(true), '-0', null];
        yield 'negative positive denied even with zero allowed' => [new Negative(true), 1, 'validation.negative.not_negative', ['allow_zero' => 'yes']];
        yield 'negative tiny decimal' => [new Negative(), '-1e-1000', null];
        yield 'negative infinity' => [new Negative(), -INF, 'validation.negative.not_numeric', ['type' => 'float']];
        yield 'before equal denied' => [new Before('2020-01-01T00:00:00Z'), '2020-01-01T00:00:00Z', 'validation.before.not_before', ['date' => '2020-01-01T00:00:00Z']];
        yield 'before equal allowed' => [new Before('2020-01-01T00:00:00Z', true), '2020-01-01T00:00:00Z', null];
        yield 'before inclusive bound exceeded' => [new Before('2020-01-01T00:00:00Z', true), '2020-01-01T00:00:00.000001Z', 'validation.before.not_before_or_equal', ['date' => '2020-01-01T00:00:00Z']];
        yield 'before with grace' => [new Before('2020-01-01T00:00:00Z', false, 2), '2020-01-01T00:01:59Z', null];
        yield 'before grace boundary' => [new Before('2020-01-01T00:00:00Z', false, 2), '2020-01-01T00:02:00Z', 'validation.before.not_before', ['date' => '2020-01-01T00:00:00Z']];
        yield 'before invalid date' => [new Before('2020-01-01T00:00:00Z'), '2020-02-30', 'validation.before.invalid_date'];
        yield 'after equal denied' => [new After('2020-01-01T00:00:00Z'), '2020-01-01T00:00:00Z', 'validation.after.not_after', ['date' => '2020-01-01T00:00:00Z']];
        yield 'after equal allowed' => [new After('2020-01-01T00:00:00Z', true), '2020-01-01T00:00:00Z', null];
        yield 'after inclusive bound exceeded' => [new After('2020-01-01T00:00:00Z', true), '2019-12-31T23:59:59.999999Z', 'validation.after.not_after_or_equal', ['date' => '2020-01-01T00:00:00Z']];
        yield 'after with grace' => [new After('2020-01-01T00:00:00Z', false, 2), '2019-12-31T23:58:01Z', null];
        yield 'after grace boundary' => [new After('2020-01-01T00:00:00Z', false, 2), '2019-12-31T23:58:00Z', 'validation.after.not_after', ['date' => '2020-01-01T00:00:00Z']];
        yield 'after invalid date' => [new After('2020-01-01T00:00:00Z'), 'not a date', 'validation.after.invalid_date'];
        yield 'boolean strict false' => [new IsBoolean(true), false, null];
        yield 'boolean strict rejects integer' => [new IsBoolean(true), 1, 'validation.is_boolean.not_boolean', ['type' => 'int']];
        yield 'boolean numeric zero' => [new IsBoolean(), 0, null];
        yield 'boolean numeric one' => [new IsBoolean(), 1, null];
        yield 'boolean case insensitive' => [new IsBoolean(), 'FALSE', null];
        yield 'boolean float denied' => [new IsBoolean(), 1.0, 'validation.is_boolean.not_boolean', ['type' => 'float']];
        yield 'boolean no whitespace normalization' => [new IsBoolean(), ' true', 'validation.is_boolean.not_boolean', ['type' => 'string']];
        yield 'file requires uploaded file' => [new FileSize(10), '/tmp/file', 'validation.file_size.not_uploaded_file', ['type' => 'string']];
    }

    #[DataProvider('sizes')]
    public function testUploadSizeFailureMetadata(int $error, ?int $size, ?string $id, array $parameters = []): void
    {
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getError')->willReturn($error);
        $file->method('getSize')->willReturn($size);
        $file->expects(self::never())->method('getStream');
        $this->testBoundsAndFailureMetadataAgree(new FileSize(10, 2), $file, $id, $parameters);
    }

    public static function sizes(): iterable
    {
        yield [UPLOAD_ERR_OK, 2, null];
        yield [UPLOAD_ERR_OK, 10, null];
        yield [UPLOAD_ERR_OK, 1, 'validation.file_size.too_small', ['min' => '2 B', 'actual' => '1 B']];
        yield [UPLOAD_ERR_OK, 11, 'validation.file_size.too_large', ['max' => '10 B', 'actual' => '11 B']];
        yield [UPLOAD_ERR_OK, null, 'validation.file_size.unknown_size'];
        yield [UPLOAD_ERR_OK, -1, 'validation.file_size.unknown_size'];
        yield [UPLOAD_ERR_PARTIAL, 3, 'validation.uploaded_file.upload_error', ['code' => UPLOAD_ERR_PARTIAL]];
    }

    private function assertFailure(true|Violations $result, string $id, array $parameters): void
    {
        self::assertInstanceOf(Violations::class, $result);
        self::assertCount(1, $result->items);
        $violation = $result->items[0];
        self::assertSame('items.0.value', (string) $violation->path);
        self::assertSame($id, $violation->messageId);
        self::assertSame($parameters, $violation->parameters);
        $dictionary = Dictionary::loadAll();
        $formatter = new MessageFormatter($dictionary);
        foreach (array_keys($dictionary->messages) as $locale) {
            $message = $formatter->format($violation, $locale);
            self::assertNotSame('', $message);
            self::assertDoesNotMatchRegularExpression('/:[a-z_][a-z_0-9]*/i', $message);
        }
    }
}
