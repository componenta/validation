<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Cidr;
use Componenta\Validation\Rule\Ip;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IpRuleContractTest extends TestCase
{
    #[DataProvider('cases')]
    public function testRulesAcceptOnlyTheConfiguredAddressFamilyAndForm(RuleInterface $rule, array $accepted, array $rejected): void
    {
        $validator = new Validator(['value' => $rule]);
        foreach ($accepted as $value) {
            self::assertTrue($rule($value));
            self::assertTrue($validator->validate(['value' => $value]));
        }
        foreach ($rejected as $value) {
            self::assertFalse($rule($value));
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => $value]));
        }
    }

    public static function cases(): iterable
    {
        yield 'any address' => [new Ip(), ['127.0.0.1', '::1', '2001:DB8::1', '::ffff:127.0.0.1'], [' 127.0.0.1', '::1 ', '127.0.0.1/32', '127.0.0.256', 'fe80::1%eth0', null, 123, "127.0.0.1\n"]];
        yield 'v4 only' => [new Ip(4), ['192.0.2.1'], ['::1', '::ffff:192.0.2.1']];
        yield 'v6 only' => [new Ip(6), ['::1', '::ffff:192.0.2.1'], ['192.0.2.1']];
        yield 'strict network' => [new Cidr(), ['192.0.2.0/24', '2001:DB8::/32', '0.0.0.0/0', '::/0', '192.0.2.1/32'], ['192.0.2.1/24', '2001:db8::1/32', '192.0.2.0', '192.0.2.0/33', '::/129', '::/00', '192.0.2.0/024', ' 192.0.2.0/24', 'fe80::%eth0/64']];
        yield 'host bits opt-in' => [new Cidr(4, true), ['192.0.2.1/24'], ['::/0', '192.0.2.0', '192.0.2.1/33']];
        yield 'v6 network' => [new Cidr(6), ['2001:db8::/32', '::ffff:192.0.2.0/120'], ['192.0.2.0/24', '2001:db8::1/32']];
    }

    public function testFactoryResolvesBothRulesAndRejectsInvalidVersion(): void
    {
        $factory = new RuleFactory();
        self::assertTrue($factory->createRule('ip(6)')('::1'));
        self::assertFalse($factory->createRule('ip(6)')('127.0.0.1'));
        self::assertTrue($factory->createRule('cidr(4,true)')('192.0.2.1/24'));
        $this->expectException(InvalidArgumentException::class);
        $factory->createRule('ip(5)');
    }
}
