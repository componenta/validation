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
    public function testInvalidBoundsAreConfigurationFailures(string $class, array $bounds, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new $class(...$bounds);
    }

    public static function invalidBounds(): iterable
    {
        foreach ([Length::class, Count::class] as $class) {
            yield $class . ' no bounds' => [$class, [], 'At least one of min, max, or exact must be specified'];
            yield $class . ' negative minimum' => [$class, ['min' => -1], 'Bounds must be nonnegative.'];
            yield $class . ' negative maximum' => [$class, ['max' => -1], 'Bounds must be nonnegative.'];
            yield $class . ' negative exact' => [$class, ['exact' => -1], 'Bounds must be nonnegative.'];
            yield $class . ' reversed' => [$class, ['min' => 10, 'max' => 9], 'Minimum bound exceeds maximum.'];
            yield $class . ' conflicting minimum' => [$class, ['min' => 1, 'exact' => 2], 'An exact bound cannot be combined with min or max.'];
            yield $class . ' conflicting maximum' => [$class, ['max' => 3, 'exact' => 2], 'An exact bound cannot be combined with min or max.'];
            yield $class . ' negative bound takes precedence over exact conflict' => [
                $class, ['min' => -1, 'exact' => 0], 'Bounds must be nonnegative.',
            ];
            yield $class . ' exact conflict takes precedence over reversed range' => [
                $class, ['min' => 2, 'max' => 1, 'exact' => 0], 'An exact bound cannot be combined with min or max.',
            ];
        }
        yield 'file negative minimum' => [FileSize::class, ['min' => -1, 'max' => 10], 'File size bounds must be nonnegative and ordered.'];
        yield 'file negative maximum' => [FileSize::class, ['max' => -1], 'File size bounds must be nonnegative and ordered.'];
        yield 'file reversed' => [FileSize::class, ['min' => 10, 'max' => 9], 'File size bounds must be nonnegative and ordered.'];
    }

    public function testZeroAndEqualBoundsRemainValid(): void
    {
        self::assertTrue((new Length(exact: 0))(''));
        self::assertTrue((new Count(min: 0, max: 0))([]));
        self::assertFalse((new Length(min: 2, max: 2))('x'));
        self::assertTrue((new Length(min: 2, max: 2))('xx'));
    }
}
