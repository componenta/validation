<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Decimal;
use Componenta\Validation\Rule\Digits;
use Componenta\Validation\Rule\Enum;
use Componenta\Validation\Rule\IsFloat;
use Componenta\Validation\Rule\Json;
use Componenta\Validation\Rule\MultipleOf;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

enum NumericStatus: int { case Active = 1; case Disabled = 0; }
enum TextStatus: string { case Active = 'active'; }
enum UnitStatus { case Active; }

final class ScalarRuleContractTest extends TestCase
{
    #[DataProvider('cases')]
    public function testPredicateAndContextualChecksAgree(RuleInterface $rule, array $accepted, array $rejected): void
    {
        $validator = new Validator(['value' => $rule]);
        foreach ($accepted as $value) {
            self::assertTrue($rule($value));
            self::assertTrue($validator->validate(['value' => $value]));
        }
        foreach ($rejected as $value) {
            self::assertFalse($rule($value));
            $errors = $validator->validate(['value' => $value]);
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
            self::assertNotSame('', $errors->toArray()['value']);
        }
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate([]));
    }

    public static function cases(): iterable
    {
        yield 'float strict' => [new IsFloat(true), [0.0, -1.5], [0, '1.5', INF, NAN, false]];
        yield 'float convertible' => [new IsFloat(), [1, 1.25, '1e-3', '-0'], ['1e999', '1e-999', NAN, INF, true, [], 'invalid']];
        yield 'digits exact' => [new Digits(3), ['001', '123'], [123, '12', '1234', ' 12', '+12', '１２３', "12\n"]];
        yield 'digits range' => [new Digits(1, 3), ['0', '01', '123'], ['', '1234', '-1']];
        yield 'decimal exact' => [new Decimal(2), ['1.20', '-1.00', '+0.00', '000.12'], [1.2, 1, '1.2', '1.200', '1e-2', '.12', '1.', '1.2a', "1.20\n"]];
        yield 'decimal range' => [new Decimal(0, 2), [0, -3, '0', '0.1', '1.23'], ['1.234', false, '', '+', ' 1']];
        yield 'multiple exact' => [new MultipleOf('0.1'), ['0.3', '-0.2', '1e10', 0, 0.3], ['0.31', '0.3000000000000000001', true, INF, NAN]];
        yield 'multiple integer precision' => [new MultipleOf(3), ['9007199254740993', -3, 0], ['9007199254740992', 4]];
        yield 'json' => [new Json(), ['{}', '[]', 'null', 'true', '42', '"text"'], [[], 42, null, '', '{', '{"x":NaN}', "\"\xff\""]];
        yield 'json depth' => [new Json(2), ['[]', '[1]'], ['[[1]]']];
        yield 'integer backed enum' => [new Enum(NumericStatus::class), [NumericStatus::Active, 1, 0], ['1', true, 1.0, 'Active', TextStatus::Active]];
        yield 'string backed enum' => [new Enum(TextStatus::class), [TextStatus::Active, 'active'], ['Active', 0, ' active', UnitStatus::Active]];
        yield 'unit enum' => [new Enum(UnitStatus::class), [UnitStatus::Active, 'Active'], ['active', 1, TextStatus::Active]];
    }

    public function testDeclarativeRulesPreserveTypedArguments(): void
    {
        $factory = new RuleFactory();
        foreach ([
            ['float(true)', 1.0, 1],
            ['digits(3)', '001', 1],
            ['decimal(2)', '1.20', '1.2'],
            ['multiple_of("0.1")', '0.3', '0.31'],
            ['json(2)', '[1]', '[[1]]'],
            ['enum(' . json_encode(NumericStatus::class, JSON_THROW_ON_ERROR) . ')', 1, '1'],
        ] as [$definition, $accepted, $rejected]) {
            $rule = $factory->createRule($definition);
            self::assertTrue($rule($accepted));
            self::assertFalse($rule($rejected));
        }
    }

    #[DataProvider('invalidConfigurations')]
    public function testMalformedConfigurationIsRejected(string $definition): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function invalidConfigurations(): iterable
    {
        foreach (['float("true")', 'digits(0)', 'digits(4,3)', 'decimal(-1)', 'decimal(3,2)', 'multiple_of(0)', 'json(0)', 'enum("stdClass")'] as $definition) {
            yield [$definition];
        }
    }
}
