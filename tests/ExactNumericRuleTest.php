<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\IsInt;
use Componenta\Validation\Rule\LessThan;
use Componenta\Validation\Rule\Negative;
use Componenta\Validation\Rule\Numeric;
use Componenta\Validation\Rule\Positive;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExactNumericRuleTest extends TestCase
{
    #[DataProvider('values')]
    public function testStandaloneAndContextualChecksAgree(RuleInterface $rule, mixed $value, bool $expected): void
    {
        self::assertSame($expected, $rule($value));
        $result = RuleHarness::validate($rule, $value, Context::currentPath('value'));
        if ($expected) {
            self::assertTrue($result);
        } else {
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
            self::assertArrayHasKey('value', $result->toArray());
        }
    }

    public static function values(): iterable
    {
        yield 'strict integer' => [new IsInt(true), 1, true];
        yield 'strict rejects string' => [new IsInt(true), '1', false];
        yield 'largest integer' => [new IsInt(), (string) PHP_INT_MAX, true];
        yield 'integer overflow' => [new IsInt(), (string) PHP_INT_MAX . '0', false];
        yield 'integral exponent' => [new IsInt(), '1.25e2', true];
        yield 'fraction' => [new IsInt(), '1.25', false];
        yield 'boolean' => [new IsInt(), true, false];
        yield 'float overflow' => [new IsInt(), -(float) PHP_INT_MIN, false];
        yield 'numeric nan' => [new Numeric(), NAN, false];
        yield 'numeric infinity' => [new Numeric(), INF, false];
        yield 'numeric mathematical decimal' => [new Numeric(), '1e999', true];
        yield 'numeric malformed' => [new Numeric(), "42\0", false];
        yield 'positive tiny exact value' => [new Positive(), '1e-999', true];
        yield 'negative tiny exact value' => [new Negative(), '-1e-999', true];
        yield 'positive rejects infinity' => [new Positive(), INF, false];
        yield 'negative rejects infinity' => [new Negative(), -INF, false];
        yield 'negative rejects zero' => [new Negative(), '-0', false];
        yield 'positive allows zero' => [new Positive(true), '-0', true];
        yield 'range exact decimal' => [new Range(max: '0.10000000000000000001'), '0.10000000000000000002', false];
        yield 'range huge value' => [new Range(max: '1e999'), '1e998', true];
    }

    public function testDeclarativeRangePreservesExactBounds(): void
    {
        $factory = new RuleFactory();
        $rule = $factory->createRule('range:0.10000000000000000001,0.10000000000000000003');
        self::assertTrue(RuleHarness::validate($rule, '0.10000000000000000002', new Context()));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($rule, '0.10000000000000000004', new Context()));
        $large = $factory->createRule('max:9223372036854775809');
        self::assertTrue(RuleHarness::validate($large, '9223372036854775809', new Context()));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($large, '9223372036854775810', new Context()));
    }

    public function testCrossFieldComparisonUsesExactDecimalValues(): void
    {
        $validator = new Validator(['high' => new GreaterThan('low'), 'low' => new LessThan('high')]);
        self::assertTrue($validator->validate(['high' => '900719925474099300000', 'low' => '900719925474099299999']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['high' => INF, 'low' => 1]));
    }

    public function testReversedNumericBoundsAreConfigurationErrors(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Range(min: '2.00000000000000000002', max: '2.00000000000000000001');
    }
}
