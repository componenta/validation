<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Count;
use Componenta\Validation\Rule\FileSize;
use Componenta\Validation\Rule\Length;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleBoundsConfigurationTest extends TestCase
{
    #[DataProvider('invalidBounds')]
    public function testInvalidBoundsAreConfigurationFailures(string $class, array $bounds): void
    {
        $this->expectException(InvalidArgumentException::class);
        new $class(...$bounds);
    }

    public static function invalidBounds(): iterable
    {
        foreach ([Length::class, Count::class] as $class) {
            yield $class . ' negative minimum' => [$class, ['min' => -1]];
            yield $class . ' negative maximum' => [$class, ['max' => -1]];
            yield $class . ' negative exact' => [$class, ['exact' => -1]];
            yield $class . ' reversed' => [$class, ['min' => 10, 'max' => 9]];
            yield $class . ' conflicting exact' => [$class, ['min' => 1, 'exact' => 2]];
        }
        yield 'file negative minimum' => [FileSize::class, ['min' => -1, 'max' => 10]];
        yield 'file negative maximum' => [FileSize::class, ['max' => -1]];
        yield 'file reversed' => [FileSize::class, ['min' => 10, 'max' => 9]];
    }

    public function testZeroAndEqualBoundsRemainValid(): void
    {
        self::assertTrue((new Length(exact: 0))(''));
        self::assertTrue((new Count(min: 0, max: 0))([]));
        self::assertFalse((new Length(min: 2, max: 2))('x'));
        self::assertTrue((new Length(min: 2, max: 2))('xx'));
    }
}
