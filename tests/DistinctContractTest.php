<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\RuleFactory;
use PHPUnit\Framework\TestCase;

final class DistinctContractTest extends TestCase
{
    public function testStrictIdentityIsNotCoercingEquality(): void
    {
        $rule = new Distinct();
        self::assertTrue($rule([1, '1', 1.0, true, null, '', false, 0, NAN, NAN, INF, -INF]));
        self::assertFalse($rule([0.0, -0.0]));
        self::assertFalse($rule([INF, INF]));
        self::assertFalse($rule(['x', 'x']));
        self::assertTrue($rule([[1], ['1']]));
        self::assertFalse($rule([[1], [1]]));
        $object = new class {
            public function __serialize(): array { throw new \LogicException('Must not serialize.'); }
        };
        self::assertTrue($rule([$object, clone $object]));
        self::assertFalse($rule([$object, $object]));
        self::assertFalse((new Distinct(strict: false))([1, '1']));
    }

    public function testSelectedKeyMustExistInEveryItem(): void
    {
        $rule = new Distinct('profile.id');
        self::assertTrue($rule([['profile' => ['id' => null]], ['profile' => ['id' => 1]]]));
        self::assertFalse($rule([['profile' => ['id' => 1]], ['profile' => []]]));
        self::assertFalse($rule([['profile' => ['id' => 1]], ['profile' => ['id' => 1]]]));
        self::assertFalse($rule([null]));
        self::assertTrue((new Distinct('a\.b'))([['a.b' => 1], ['a.b' => 2]]));
    }

    public function testCaseFoldingAndFactoryOptions(): void
    {
        $rule = (new RuleFactory())->createRule('distinct(null,true,true)');
        self::assertFalse($rule(['Straße', 'STRASSE']));
        self::assertFalse($rule(["\xff"]));
        self::assertTrue($rule(['É', 'b']));
        self::assertTrue((new Distinct())(['Straße', 'STRASSE']));
    }

    public function testLargeScalarArray(): void
    {
        $rule = new Distinct();
        $values = range(0, 9999);
        self::assertTrue($rule($values));
        $values[] = 1234;
        self::assertFalse($rule($values));
    }
}
