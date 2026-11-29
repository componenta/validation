<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegacyConditionPrecisionTest extends TestCase
{
    #[DataProvider('conditions')]
    public function testLossyLegacyConditionNumbersCannotSilentlySkipConstraints(string $definition): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule($definition);
    }

    public static function conditions(): iterable
    {
        foreach (['9007199254740993.0', '0.10000000000000000001', '1e999', '1e-999'] as $number) {
            yield ["required_if:amount,$number"];
            yield ["prohibited_if:amount,$number"];
            yield ["exclude_if:amount,$number|required"];
            yield ["when:amount:$number,required"];
        }
    }

    public function testRepresentableLegacyAndExplicitDecimalStringConditionsRemainDistinct(): void
    {
        $factory = new RuleFactory();
        $legacy = new Validator(['value' => $factory->createRule('required_if:amount,1.5')]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $legacy->validate(['amount' => 1.5]));
        self::assertTrue($legacy->validate(['amount' => '1.5']));

        $typed = new Validator(['value' => $factory->createRule('required_if("amount","9007199254740993.0")')]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $typed->validate(['amount' => '9007199254740993.0']));
        self::assertTrue($typed->validate(['amount' => 9007199254740992.0]));
    }

    public function testDirectStringWhenUsesSameNumericContract(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new When('amount:9007199254740993.0', new Required());
    }
}
