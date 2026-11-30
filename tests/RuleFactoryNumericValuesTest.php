<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleFactoryNumericValuesTest extends TestCase
{
    #[DataProvider('bounds')]
    public function testNumericBoundsPreserveTheValueOfDirectRules(string $definition, Range $controlRule, int|float $accepted, int|float $rejected): void
    {
        $control = new Validator(['value' => $controlRule]);
        self::assertTrue($control->validate(['value' => $accepted]));
        $expected = $control->validate(['value' => $rejected]);
        self::assertInstanceOf(Violations::class, $expected);

        $validator = new Validator(['value' => (new RuleFactory())->createRule($definition)]);

        self::assertTrue($validator->validate(['value' => $accepted]));
        $errors = $validator->validate(['value' => $rejected]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(RuleHarness::metadata($expected), RuleHarness::metadata($errors));
    }

    public static function bounds(): iterable
    {
        yield 'minimum exponent' => ['min(1e-2)', new Range(min: 0.01), 0.02, 0.005];
        yield 'maximum exponent' => ['max(1e-2)', new Range(max: 0.01), 0.005, 0.02];
        yield 'range exponent' => ['range(1e-2,2e-2)', new Range(min: 0.01, max: 0.02), 0.015, 0.025];
        yield 'negative bound' => ['min(-1e-2)', new Range(min: -0.01), -0.005, -0.02];
        yield 'positive exponent' => ['min(1e2)', new Range(min: 100.0), 150, 99];
        yield 'uppercase exponent' => ['max(2E+2)', new Range(max: 200.0), 200, 201];
        yield 'decimal control' => ['min(0.01)', new Range(min: 0.01), 0.02, 0.005];
        yield 'integer control' => ['max(2)', new Range(max: 2), 2, 3];
    }

    #[DataProvider('conditions')]
    public function testConditionalRulesPreserveTheExpectedValueAndType(string $literal, mixed $active, mixed $inactive): void
    {
        $factory = new RuleFactory();
        $required = new Validator(['value' => $factory->createRule('required_if("level",' . $literal . ')')]);
        $prohibited = new Validator(['value' => $factory->createRule('prohibited_if("level",' . $literal . ')')]);

        $missing = $required->validate(['level' => $active]);
        self::assertInstanceOf(Violations::class, $missing);
        self::assertSame('validation.required', $missing->groupByPath()['value'][0]->messageId);
        self::assertTrue($required->validate(['level' => $active, 'value' => 'present']));
        self::assertTrue($required->validate(['level' => $inactive]));

        $unexpected = $prohibited->validate(['level' => $active, 'value' => 'present']);
        self::assertInstanceOf(Violations::class, $unexpected);
        self::assertSame('validation.prohibited', $unexpected->groupByPath()['value'][0]->messageId);
        self::assertTrue($prohibited->validate(['level' => $active]));
        self::assertTrue($prohibited->validate(['level' => $inactive, 'value' => 'present']));
    }

    public static function conditions(): iterable
    {
        yield 'fractional exponent' => ['1e-2', 0.01, 0];
        yield 'positive exponent remains float' => ['1e2', 100.0, 100];
        yield 'uppercase exponent remains float' => ['2E+2', 200.0, 200];
        yield 'negative value with exponent' => ['-1e-2', -0.01, 0];
        yield 'integer remains int' => ['2', 2, 2.0];
        yield 'negative integer remains int' => ['-2', -2, -2.0];
        yield 'zero remains int' => ['0', 0, false];
        yield 'decimal remains float' => ['0.01', 0.01, '0.01'];
        yield 'boolean control' => ['true', true, 'true'];
        yield 'null control' => ['null', null, 'null'];
    }

    #[DataProvider('typedBounds')]
    public function testExplicitNumericStringsRetainTheirTypeAndSpellingInViolations(
        string $name,
        array $arguments,
        mixed $accepted,
        mixed $rejected,
        string $messageId,
        array $parameters,
    ): void {
        $factory = new RuleFactory();
        $definition = $name . '(' . implode(',', array_map(
            static fn ($value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $arguments,
        )) . ')';

        $direct = match ($name) {
            'min' => new Range(min: $arguments[0]),
            'max' => new Range(max: $arguments[0]),
            default => new Range(...$arguments),
        };

        foreach ([$direct, $factory->createNamed($name, $arguments), $factory->createRule($definition)] as $rule) {
            $validator = new Validator(['value' => $rule]);
            self::assertTrue($validator->validate(['value' => $accepted]));
            $result = $validator->validate(['value' => $rejected]);
            self::assertInstanceOf(Violations::class, $result);
            self::assertCount(1, $result);
            self::assertSame('value', $result->items[0]->path->value);
            self::assertSame($messageId, $result->items[0]->messageId);
            self::assertSame($parameters, $result->items[0]->parameters);
        }
    }

    public static function typedBounds(): iterable
    {
        yield 'integer string with leading zeros' => ['min', ['001'], 1, 0, 'validation.range.too_small', ['min' => '001']];
        yield 'decimal spelling' => ['max', ['2.00'], 2, '2.00001', 'validation.range.too_large', ['max' => '2.00']];
        yield 'exponent spelling' => ['min', ['1e2'], 100, 99, 'validation.range.too_small', ['min' => '1e2']];
        yield 'very large integer' => ['max', ['9223372036854775809'], '9223372036854775809', '9223372036854775810', 'validation.range.too_large', ['max' => '9223372036854775809']];
        yield 'very small decimal' => ['min', ['1e-999'], '1e-999', '0', 'validation.range.too_small', ['min' => '1e-999']];
        yield 'mixed types' => ['range', ['1.00', 2], 1, 3, 'validation.range.out_of_range', ['min' => '1.00', 'max' => 2]];
        yield 'upper only' => ['range', [null, '1.0'], 1, 2, 'validation.range.too_large', ['max' => '1.0']];
        yield 'native float remains float' => ['max', [2.0], 2, 3, 'validation.range.too_large', ['max' => 2.0]];
    }
}
