<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleFactoryParameterContractTest extends TestCase
{
    #[DataProvider('unaryCases')]
    public function testFactoryPreservesConstructorOptionsAndDefaults(array $definitions, array $accepted, array $rejected): void
    {
        $factory = new RuleFactory();
        $path = FieldPath::fromString('value');
        $context = new RuleContext(now: new \DateTimeImmutable('2025-01-01T12:00:00Z'));
        foreach ($definitions as $definition) {
            $rule = $factory->createRule($definition);
            self::assertIsCallable($rule, $definition);
            foreach ($accepted as $value) {
                self::assertTrue($rule($value), $definition);
                self::assertTrue($rule->validate(FieldValue::present($path, $value), $context), $definition);
            }
            foreach ($rejected as $value) {
                self::assertFalse($rule($value), $definition);
                $failure = $rule->validate(FieldValue::present($path, $value), $context);
                self::assertInstanceOf(RuleFailure::class, $failure, $definition);
                self::assertSame('value', $failure->violations[0]->path->value);
            }
        }
    }

    public static function unaryCases(): iterable
    {
        yield 'integer default' => [['int', 'integer', 'is_int'], [1, '1'], [1.5, true, '1.5']];
        yield 'integer strict' => [['int(true)', 'integer:STRICT', 'is_int:1'], [1], ['1', 1.0, true]];
        yield 'float default' => [['float', 'is_float'], [1, 1.5, '1.5'], [true, 'invalid', INF]];
        yield 'float strict' => [['float(true)', 'is_float:strict'], [1.5, 1.0], [1, '1.5', INF]];
        yield 'boolean default' => [['boolean', 'bool', 'is_bool'], [true, false, '0', 1], [1.0, 'yes']];
        yield 'boolean strict' => [['boolean(true)', 'bool:strict', 'is_bool:1'], [true, false], ['0', 1]];
        yield 'array default' => [['array', 'is_array'], [[], ['x' => 1]], [null, '[]']];
        yield 'array list' => [['array(true)', 'is_array:list'], [[], [0, 1]], [['x' => 1], [1 => 'x']]];
        yield 'alpha Unicode' => [['alpha', 'alpha(false)', 'alpha:0'], ['Ada', 'Pérez'], ['a1', '']];
        yield 'alpha ASCII' => [['alpha(true)', 'alpha:ASCII'], ['Ada'], ['Pérez', 'a1']];
        yield 'alphanumeric Unicode' => [['alpha_num', 'alpha_num:false'], ['Pérez2'], ['a-b']];
        yield 'alphanumeric ASCII' => [['alpha_num(true)', 'alpha_num:ascii'], ['Ada2'], ['Pérez2', 'a-b']];
        yield 'alpha dash Unicode' => [['alpha_dash', 'alpha_dash:false'], ['Pérez-2'], ['a.b']];
        yield 'alpha dash ASCII' => [['alpha_dash(true)', 'alpha_dash:ascii'], ['Ada-2'], ['Pérez-2', 'a.b']];
        yield 'positive default' => [['positive', 'positive(false)'], ['1e-1000'], [0, -1, NAN]];
        yield 'positive including zero' => [['positive(true)', 'positive:TRUE'], [0, 1], [-1, INF]];
        yield 'negative default' => [['negative', 'negative(false)'], [-1], [0, 1]];
        yield 'negative including zero' => [['negative(true)', 'negative:1'], [0, -1], [1, -INF]];
        yield 'length both bounds' => [['length(2,4)', 'length:2,4'], ['ab', 'abcd'], ['a', 'abcde']];
        yield 'length only max' => [['length(null,2)', 'length:,2'], ['', 'éé'], ['abc']];
        yield 'count both bounds' => [['count(1,2)', 'count:1,2'], [[1], [1, 2]], [[], [1, 2, 3]]];
        yield 'count only max' => [['count(null,1)', 'count:,1'], [[], [1]], [[1, 2], 'abc']];
        yield 'count exact' => [['count(null,null,2)', 'count:,,2'], [[1, 2]], [[1], [1, 2, 3]]];
        yield 'date absolute default and relative' => [['date', 'date(true)'], ['2025-01-01', 'tomorrow'], ['2025-02-30']];
        yield 'date absolute only' => [['date(false)', 'date:false'], ['2025-01-01'], ['tomorrow', '2025-02-30']];
        yield 'date range timezone' => [['date_range("2025-01-01T00:00:00","2025-01-01T01:00:00","Europe/Stockholm")'], ['2024-12-31T23:00:00Z', '2025-01-01T00:00:00Z'], ['2024-12-31T22:59:59Z', '2025-01-01T00:00:01Z']];
        yield 'date range lower only' => [['date_range("2025-01-01")'], ['2025-01-01', '2025-01-02'], ['2024-12-31', 'tomorrow']];
        yield 'date range upper only' => [['date_range(null,"2025-01-01")'], ['2024-12-31', '2025-01-01'], ['2025-01-02', 'invalid']];
        yield 'before default exclusive' => [['before("2025-01-01")'], ['2024-12-31'], ['2025-01-01', '2025-01-02']];
        yield 'after default exclusive' => [['after("2025-01-01")'], ['2025-01-02'], ['2025-01-01', '2024-12-31']];
        yield 'before explicit inclusive grace' => [['before("2025-01-01",true,1)', 'before_or_equal("2025-01-01",1)'], ['2025-01-01T00:01:00Z'], ['2025-01-01T00:01:01Z']];
        yield 'after explicit inclusive grace' => [['after("2025-01-01",true,1)', 'after_or_equal("2025-01-01",1)'], ['2024-12-31T23:59:00Z'], ['2024-12-31T23:58:59Z']];
        yield 'IPv4' => [['ip(4)', 'ip:4'], ['192.0.2.1'], ['2001:db8::1', '192.0.2.256']];
        yield 'IPv6' => [['ip(6)', 'ip:6'], ['2001:db8::1'], ['192.0.2.1']];
        yield 'CIDR host bits denied' => [['cidr(4)', 'cidr:4'], ['192.0.2.0/24'], ['192.0.2.1/24', '2001:db8::/32']];
        yield 'CIDR host bits allowed' => [['cidr(4,true)', 'cidr:4,true'], ['192.0.2.1/24'], ['2001:db8::/32', '192.0.2.1/33']];
        yield 'UUID nil permitted' => [['uuid(null,true,false)'], ['00000000-0000-0000-0000-000000000000', '550e8400-e29b-41d4-a716-446655440000'], ['ffffffff-ffff-ffff-ffff-ffffffffffff']];
        yield 'UUID max permitted' => [['uuid(null,false,true)'], ['ffffffff-ffff-ffff-ffff-ffffffffffff'], ['00000000-0000-0000-0000-000000000000']];
        yield 'distinct defaults' => [['distinct', 'distinct()'], [[1, '1'], ['A', 'a']], [[1, 1]]];
        yield 'distinct selected loose casefold' => [['distinct("id",false,true)'], [[['id' => 'a'], ['id' => 'b']]], [[['id' => 'A'], ['id' => 'a']], [['id' => 1], ['id' => '1']], [['id' => 1], []]]];
        yield 'json default depth' => [['json', 'json()'], [str_repeat('[', 511) . '0' . str_repeat(']', 511)], [str_repeat('[', 512) . '0' . str_repeat(']', 512)]];
    }

    #[DataProvider('relatedCases')]
    public function testFactoryPreservesCrossFieldComparisonMode(array $definitions, array $accepted, array $rejected): void
    {
        $factory = new RuleFactory();
        foreach ($definitions as $definition) {
            $rule = $factory->createRule($definition);
            foreach ([[$accepted, true], [$rejected, false]] as [$cases, $success]) {
                foreach ($cases as [$value, $other]) {
                    $result = $rule->validate(
                        FieldValue::present(FieldPath::fromString('value'), $value),
                        new RuleContext(['value' => $value, 'other' => $other, 'confirmation' => $other]),
                    );
                    if ($success) {
                        self::assertTrue($result, $definition);
                    } else {
                        self::assertInstanceOf(RuleFailure::class, $result, $definition);
                    }
                    self::assertSame($success, $rule($value, $other), $definition);
                }
            }
        }
    }

    public static function relatedCases(): iterable
    {
        yield 'equals default strict' => [['equals("other")', 'equals:other'], [[1, 1], [null, null]], [[1, '1'], [1, 2]]];
        yield 'equals loose' => [['equals("other",false)', 'equals:other,false'], [[1, '1']], [[1, 2]]];
        yield 'not equals default strict' => [['not_equals("other")', 'not_equals:other'], [[1, '1']], [[1, 1]]];
        yield 'not equals loose' => [['not_equals("other",false)', 'not_equals:other,false'], [[1, 2]], [[1, '1']]];
        yield 'greater strict' => [['gt("other")', 'gt:other'], [[2, 1]], [[1, 1], [0, 1], [null, 1]]];
        yield 'greater inclusive' => [['gte("other")', 'gt("other",true)', 'gte:other'], [[1, 1], [2, 1]], [[0, 1], [null, 1]]];
        yield 'less strict' => [['lt("other")', 'lt:other'], [[0, 1]], [[1, 1], [2, 1], [null, 1]]];
        yield 'less inclusive' => [['lte("other")', 'lt("other",true)', 'lte:other'], [[1, 1], [0, 1]], [[2, 1], [null, 1]]];
        yield 'confirmation default and explicit' => [['confirmed', 'confirmed("other")'], [[1, 1], [null, null]], [[1, '1']]];
    }

    #[DataProvider('invalidNamedArguments')]
    public function testNamedFactoryRejectsWrongArgumentTypes(string $name, array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createNamed($name, $arguments);
    }

    public static function invalidNamedArguments(): iterable
    {
        yield ['int', ['true']];
        yield ['array', [1]];
        yield ['count', [1.0]];
        yield ['count', ['min' => 1]];
        yield ['length', [1, 2, 3, 4]];
        yield ['equals', ['other', 1]];
        yield ['equals', ['']];
        yield ['date', [null]];
        yield ['date_range', [null, null, 'UTC']];
        yield ['range', [INF]];
        yield ['literal', [NAN]];
        yield ['in', [[]]];
        yield ['arrayof', ['required']];
        yield ['nullable', []];
        yield ['sometimes', [new Required(), new Required()]];
        yield ['exclude_if', ['other', true]];
        yield ['when', ['other', true, 'required']];
        yield ['required_with', []];
        yield ['file_size', [1.0]];
    }

    public function testRegexFactoryPreservesCustomFailureId(): void
    {
        foreach ([['regex("~^ok$~","custom.regex")', 'bad'], ['not_regex("~^bad$~","custom.regex")', 'bad']] as [$definition, $value]) {
            $rule = (new RuleFactory())->createRule($definition);
            $result = $rule->validate(FieldValue::present(FieldPath::fromString('value'), $value), new RuleContext());
            self::assertInstanceOf(RuleFailure::class, $result);
            self::assertSame('custom.regex', $result->violations[0]->messageId);
        }
    }
}
