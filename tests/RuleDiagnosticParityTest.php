<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Accepted;
use Componenta\Validation\Rule\AllowedKeys;
use Componenta\Validation\Rule\Alpha;
use Componenta\Validation\Rule\AlphaDash;
use Componenta\Validation\Rule\AlphaNumeric;
use Componenta\Validation\Rule\ArrayOf;
use Componenta\Validation\Rule\DateFormat;
use Componenta\Validation\Rule\DateRange;
use Componenta\Validation\Rule\DateTime;
use Componenta\Validation\Rule\IsString;
use Componenta\Validation\Rule\NotRegex;
use Componenta\Validation\Rule\Regex;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RequiredKeys;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Time;
use Componenta\Validation\Rule\Timezone;
use Componenta\Validation\Rule\Url;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleDiagnosticParityTest extends TestCase
{
    /** Each case provides independently specified success/failure and exact diagnostic metadata. */
    #[DataProvider('cases')]
    public function testDirectAndDeclarativeRulesAgreeWithThePublicContract(
        RuleInterface $direct,
        string $definition,
        array $accepted,
        array $rejected,
        string $missingId,
        array $missingParameters = [],
    ): void {
        $factory = new RuleFactory();
        foreach ([$direct, $factory->createRule($definition)] as $rule) {
            $validator = new Validator(['input' => $rule]);
            foreach ($accepted as $value) {
                self::assertTrue($rule($value), $definition);
                self::assertTrue($validator->validate(['input' => $value]), $definition);
            }
            foreach ($rejected as [$value, $id, $parameters]) {
                self::assertFalse($rule($value), $definition);
                $result = $validator->validate(['input' => $value]);
                self::assertInstanceOf(Violations::class, $result, $definition);
                self::assertSame([['input', ['input'], $id, $parameters]], RuleHarness::metadata($result));
            }
            $result = $validator->validate([]);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([['input', ['input'], $missingId, $missingParameters]], RuleHarness::metadata($result));
        }
    }

    public function testAlphaRulesPreserveEachPathAndDistinguishStringableObjectsFromInvalidStrings(): void
    {
        $context = new RuleContext();
        $stringable = FieldPath::fromString('Letters');
        foreach ([new Alpha(), new AlphaNumeric(), new AlphaDash()] as $rule) {
            foreach ([
                ['rows.0.name', $stringable, $rule::NOT_STRING_MESSAGE_ID, ['type' => FieldPath::class]],
                ['rows.1.name', 'invalid!', $rule::INVALID_MESSAGE_ID, []],
            ] as [$name, $value, $id, $parameters]) {
                $path = FieldPath::fromString($name);
                $result = $rule->validate(FieldValue::present($path, $value), $context);

                self::assertInstanceOf(Violations::class, $result);
                self::assertCount(1, $result);
                self::assertSame($path, $result->items[0]->path);
                self::assertSame($id, $result->items[0]->messageId);
                self::assertSame($parameters, $result->items[0]->parameters);
            }
        }
    }

    public static function cases(): iterable
    {
        $accepted = 'validation.accepted.not_accepted';
        yield 'affirmative values without coercion' => [
            new Accepted(), 'accepted',
            [true, 1, '1', 'true', 'TrUe', 'on', 'ON', 'yes', 'YES'],
            array_map(static fn ($value): array => [$value, $accepted, []],
                [false, 0, 2, -1, 1.0, '0', '01', '1.0', 'false', 'off', 'no', '', ' yes', "yes\n", null, []]),
            $accepted,
        ];

        $string = 'validation.is_string.not_string';
        yield 'string type does not imply nonempty or Unicode' => [
            new IsString(), 'string', ['', '0', ' ', "\0", "\xff", 'é'],
            [[0, $string, ['type' => 'int']], [false, $string, ['type' => 'bool']],
                [null, $string, ['type' => 'null']], [[], $string, ['type' => 'array']]],
            $string, ['type' => 'null'],
        ];

        foreach ([
            [new Alpha(), 'alpha', 'alpha', ['a', 'éЖ', "e\u{0301}"], ['a1', '-a', "\u{0301}a"]],
            [new Alpha(true), 'alpha(true)', 'alpha', ['aZ'], ['é', 'a1', 'a-']],
            [new AlphaNumeric(), 'alpha_num', 'alpha_numeric', ['a1', 'é١', "e\u{0301}1"], ['a-', "1\u{0301}"]],
            [new AlphaNumeric(true), 'alpha_num(true)', 'alpha_numeric', ['aZ09'], ['é', '١', 'a-']],
            [new AlphaDash(), 'alpha_dash', 'alpha_dash', ['a-1_', 'é١', "e\u{0301}_"], ["_\u{0301}", 'a!']],
            [new AlphaDash(true), 'alpha_dash(true)', 'alpha_dash', ['aZ09-_'], ['é', '١', 'a!']],
        ] as [$rule, $definition, $prefix, $valid, $invalid]) {
            $type = 'validation.' . $prefix . '.not_string';
            $format = 'validation.' . $prefix . '.invalid';
            yield $definition => [
                $rule, $definition, $valid,
                [[42, $type, ['type' => 'int']], [null, $type, ['type' => 'null']],
                    ...array_map(static fn ($value): array => [$value, $format, []], [...$invalid, '', "\xff", "a\n"])],
                $type, ['type' => 'null'],
            ];
        }

        yield 'required array keys accept null and false values' => [
            new RequiredKeys(['a', 1]), 'required_keys("a",1)',
            [['a' => null, 1 => false], ['a' => '', 1 => 0, 'extra' => 'allowed']],
            [[[], 'validation.required_keys', []], [['a' => null], 'validation.required_keys', []],
                [['a' => 1, '01' => 2], 'validation.required_keys', []], [false, 'validation.required_keys', []]],
            'validation.required_keys',
        ];

        yield 'allowed keys ignore associated values' => [
            new AllowedKeys(['a', 1]), 'allowed_keys("a",1)',
            [[], ['a' => null, '1' => false]],
            [[['01' => 1], 'validation.allowed_keys', []], [null, 'validation.allowed_keys', []]],
            'validation.allowed_keys',
        ];

        yield 'array of values distinguishes wrong container type' => [
            new ArrayOf(new Required()), 'arrayof(required)', [[], ['a' => 0, 'b' => false]],
            [[null, 'validation.array_of.not_array', ['type' => 'null']], ['text', 'validation.array_of.not_array', ['type' => 'string']]],
            'validation.array_of.not_array', ['type' => 'null'],
        ];

        yield 'absolute instant' => [
            new DateTime(), 'date_time',
            [0, -1, new DateTimeImmutable('2024-02-29T12:00:00Z'), '2024-02-29T12:00:00Z', '2024-02-29T12:00:00'],
            array_map(static fn ($value): array => [$value, 'validation.date_time.invalid', []],
                [false, null, 0.0, '0', '2024-02-29', '2024-02-29T12:00', '2024-02-30T12:00:00Z', 'tomorrow']),
            'validation.date_time.invalid',
        ];

        yield 'time of day' => [
            new Time(), 'time', ['00:00', '23:59:59', '12:00:00.1', '12:00:00.123456'],
            array_map(static fn ($value): array => [$value, 'validation.time.invalid', []],
                ['24:00', '12:60', '12:00:60', '12:00.1', '12:00:00.1234567', "12:00\n", 1200, null]),
            'validation.time.invalid',
        ];

        yield 'timezone identifier' => [
            new Timezone(), 'timezone', ['UTC', 'Europe/Stockholm'],
            array_map(static fn ($value): array => [$value, 'validation.timezone.invalid', []],
                ['utc', 'europe/Stockholm', '+02:00', 'invalid/zone', '', null, 0]),
            'validation.timezone.invalid',
        ];

        yield 'formatted date' => [
            new DateFormat('Y-m-d'), 'date_format("Y-m-d")', ['2024-02-29', '2025-01-01'],
            [['2025-02-29', 'validation.date_format.invalid_format', ['format' => 'Y-m-d']],
                ['2024-2-29', 'validation.date_format.invalid_format', ['format' => 'Y-m-d']],
                [null, 'validation.date_format.not_string', ['type' => 'null']],
                [20240101, 'validation.date_format.not_string', ['type' => 'int']]],
            'validation.date_format.not_string', ['type' => 'null'],
        ];

        yield 'regular expression' => [
            new Regex('~^[a-z]+$~Du'), 'regex("~^[a-z]+$~Du")', ['abc'],
            [['a1', 'validation.regex.no_match', []], ["\xff", 'validation.regex.invalid_encoding', []],
                [42, 'validation.regex.not_string', ['type' => 'int']]],
            'validation.regex.not_string', ['type' => 'null'],
        ];

        yield 'negated regular expression' => [
            new NotRegex('~^[a-z]+$~Du'), 'not_regex("~^[a-z]+$~Du")', ['123'],
            [['abc', 'validation.not_regex.match', []], ["\xff", 'validation.regex.invalid_encoding', []],
                [42, 'validation.regex.not_string', ['type' => 'int']]],
            'validation.regex.not_string', ['type' => 'null'],
        ];

        yield 'URL rejection diagnostics' => [
            new Url(['HTTPS', 'https', 'http']), 'url("HTTPS","https","http")', ['https://example.com', 'http://example.com'],
            [['ftp://example.com', 'validation.url.invalid_protocol', ['protocols' => 'https, http']],
                ['not a URL', 'validation.url.invalid', []], [42, 'validation.url.not_string', ['type' => 'int']]],
            'validation.url.not_string', ['type' => 'null'],
        ];
    }

    public function testHistoricalTimezoneAliasesFollowTheInstalledDatabase(): void
    {
        $known = \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC);
        $rule = new Timezone();
        $validator = new Validator(['input' => $rule]);
        // System tzdata distributions need not ship the same historical aliases.
        foreach (['US/Eastern', 'US/Pacific', 'Asia/Calcutta', 'Europe/Kiev'] as $alias) {
            $expected = in_array($alias, $known, true);
            self::assertSame($expected, $rule($alias), $alias);
            $result = $validator->validate(['input' => $alias]);
            if ($expected) {
                self::assertTrue($result);
            } else {
                self::assertInstanceOf(Violations::class, $result);
                self::assertSame([['input', ['input'], 'validation.timezone.invalid', []]], RuleHarness::metadata($result));
            }
        }
    }

    #[DataProvider('dateBounds')]
    public function testDateRangeReportsTheExactConfiguredBound(
        DateRange $rule,
        mixed $accepted,
        mixed $rejected,
        string $id,
        array $parameters,
    ): void {
        $validator = new Validator(['date' => $rule]);
        self::assertTrue($rule($accepted));
        self::assertTrue($validator->validate(['date' => $accepted]));
        self::assertFalse($rule($rejected));
        $result = $validator->validate(['date' => $rejected]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([['date', ['date'], $id, $parameters]], RuleHarness::metadata($result));
    }

    public static function dateBounds(): iterable
    {
        yield 'lower inclusive' => [
            new DateRange(min: '2024-01-01T00:00:00.123456Z'),
            '2024-01-01T00:00:00.123456Z', '2024-01-01T00:00:00.123455Z',
            'validation.range.too_small', ['min' => '2024-01-01 00:00:00.123456+00:00'],
        ];
        yield 'upper inclusive' => [
            new DateRange(max: '2024-01-01T01:00:00.123456+01:00'),
            '2024-01-01T00:00:00.123456Z', '2024-01-01T00:00:00.123457Z',
            'validation.range.too_large', ['max' => '2024-01-01 01:00:00.123456+01:00'],
        ];
        yield 'equal bounds' => [
            new DateRange('2024-01-01', '2024-01-01'),
            '2024-01-01', '2024-01-02', 'validation.range.out_of_range',
            ['min' => '2024-01-01 00:00:00.000000+00:00', 'max' => '2024-01-01 00:00:00.000000+00:00'],
        ];
        yield 'invalid value' => [
            new DateRange(max: '2024-01-01'), '2024-01-01', 'tomorrow',
            'validation.range.invalid_date', [],
        ];
    }

    #[DataProvider('invalidDateBounds')]
    public function testInvalidDateRangesAreConfigurationErrors(mixed $min, mixed $max): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Absolute date range bounds must be valid and ordered.');
        new DateRange($min, $max);
    }

    public static function invalidDateBounds(): iterable
    {
        yield 'no bounds' => [null, null];
        yield 'invalid minimum' => ['2025-02-29', null];
        yield 'invalid maximum' => [null, '2025-02-29'];
        yield 'reversed' => ['2024-01-02', '2024-01-01'];
    }
}
