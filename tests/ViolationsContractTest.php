<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class ViolationsContractTest extends TestCase
{
    public function testConstructionRequiresAViolation(): void
    {
        $this->expectException(\ArgumentCountError::class);
        new Violations();
    }

    public function testIterationPreservesOrderAndGroupingPreservesRepeatedPaths(): void
    {
        $path = FieldPath::fromString('items.0.id');
        $first = new Violation($path, 'first');
        $other = new Violation(FieldPath::fromString('other'), 'second');
        $last = new Violation($path, 'third');
        $result = new Violations($first, $other, $last);
        self::assertCount(3, $result);
        self::assertSame([$first, $other, $last], $result->items);
        self::assertSame([$first, $other, $last], iterator_to_array($result));
        self::assertSame(['items.0.id' => [$first, $last], 'other' => [$other]], $result->groupByPath());
        $group = $result->groupByPath();
        unset($group['items.0.id']);
        self::assertCount(3, $result);
    }

    public function testSerializationRoundTripPreservesAllMetadata(): void
    {
        $result = new Violations(
            new Violation(FieldPath::fromString('0'), 'first', ['value' => false]),
            new Violation(FieldPath::fromString('0'), 'second', ['value' => null]),
        );
        $copy = unserialize(serialize($result));
        self::assertInstanceOf(Violations::class, $copy);
        self::assertSame([
            ['0', ['0'], 'first', ['value' => false]],
            ['0', ['0'], 'second', ['value' => null]],
        ], RuleHarness::metadata($copy));
        self::assertCount(2, $copy);
    }

    #[DataProvider('invalidSerializedLists')]
    public function testDeserializationRejectsBrokenInvariant(array $data): void
    {
        $result = (new ReflectionClass(Violations::class))->newInstanceWithoutConstructor();
        $this->expectException(InvalidArgumentException::class);
        $result->__unserialize($data);
    }

    public static function invalidSerializedLists(): iterable
    {
        yield [[]];
        yield [[null]];
        yield [['invalid']];
        yield [['first' => new Violation(FieldPath::fromString('x'), 'first')]];
    }
}
