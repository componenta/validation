<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Attribute\RuleAttribute;
use Componenta\Validation\Rule\Cidr;
use Componenta\Validation\Rule\Contains;
use Componenta\Validation\Rule\EndsWith;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\LessThan;
use Componenta\Validation\Rule\Literal;
use Componenta\Validation\Rule\NotRegex;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\Regex;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Rule\StartsWith;
use Componenta\Validation\Rule\Uuid;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DirectRuleConfigurationTest extends TestCase
{
    /** @param class-string<RuleInterface> $rule */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsAtConstruction(string $rule, array $arguments, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        new $rule(...$arguments);
    }

    public static function invalidConfigurations(): iterable
    {
        yield 'empty alternative substring' => [Contains::class, ['ok', ''], 'Matching strings must not be empty.'];
        yield 'empty first prefix' => [StartsWith::class, ['', 'ok'], 'Matching strings must not be empty.'];
        yield 'empty last suffix' => [EndsWith::class, ['a', 'b', ''], 'Matching strings must not be empty.'];
        yield 'no lower or upper limit' => [Range::class, [], 'A range requires at least one bound.'];
        yield 'infinite literal' => [Literal::class, [INF], 'Literal must be finite.'];
        yield 'NaN literal' => [Literal::class, [NAN], 'Literal must be finite.'];
        yield 'empty lower field' => [GreaterThan::class, [''], 'A comparison field reference is required.'];
        yield 'empty upper field' => [LessThan::class, [''], 'A comparison field reference is required.'];
        yield 'unknown network version' => [Cidr::class, [5], 'IP version must be 4 or 6.'];
        yield 'empty match message' => [Regex::class, ['/abc/', ''], 'Message ID must not be empty.'];
        yield 'empty mismatch message' => [NotRegex::class, ['/abc/', ''], 'Message ID must not be empty.'];
    }

    public function testParameterlessRuleAttributeBuildsARequiredPredicate(): void
    {
        $rule = (new RuleAttribute('required'))->buildRule(new RuleFactory());

        self::assertTrue($rule(0));
        self::assertFalse($rule(" \t"));
    }

    public function testInvalidRuleIdentifiesTheOffendingField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Rule at key 'title' must implement RuleInterface");

        new Rules(['id' => new Required(), 'title' => 'required']);
    }

    public function testRuleSnapshotPreservesFieldOrderAndPredicatesAcrossSerialization(): void
    {
        $rules = new Rules(['item.price' => new Range(min: 0), 'item.name' => new Required()]);
        $copy = unserialize(serialize($rules), ['allowed_classes' => [Rules::class, Range::class, Required::class]]);

        self::assertSame(['item.price', 'item.name'], array_keys($copy->items));
        self::assertTrue($copy->items['item.price'](0));
        self::assertFalse($copy->items['item.price'](-1));
        self::assertFalse($copy->items['item.name'](''));
    }

    public function testIpv6ConstraintChecksTheNetworkFamily(): void
    {
        $network = new Cidr(version: 6);

        self::assertTrue($network('2001:db8::/32'));
        self::assertFalse($network('192.0.2.0/24'));
    }

    public function testMalformedUuidOfCanonicalLengthIsAnInputFailure(): void
    {
        $uuid = new Uuid(version: 4);

        self::assertTrue($uuid('d35c7441-e8b1-42b7-8884-ee0a2ce0cf47'));
        self::assertFalse($uuid('d35c7441-e8b1-42b7-8884-ee0a2ce0cf4z'));
    }
}
