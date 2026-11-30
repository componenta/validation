<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Walker\Target;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class SerializedValueContractTest extends TestCase
{
    #[DataProvider('malformedPaths')]
    public function testMalformedSegmentsCannotCreateOrRestoreAPath(array $segments, string $message): void
    {
        foreach ([
            static fn () => FieldPath::fromSegments($segments),
            static function () use ($segments): void {
                $path = (new ReflectionClass(FieldPath::class))->newInstanceWithoutConstructor();
                $path->__unserialize($segments);
            },
        ] as $construct) {
            try {
                $construct();
                self::fail('Malformed path was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public static function malformedPaths(): iterable
    {
        yield 'empty list' => [[], 'Field path requires a non-empty list of segments.'];
        yield 'non-list' => [[1 => 'x'], 'Field path requires a non-empty list of segments.'];
        yield 'null segment' => [[null], 'Field path segments must be strings or integers.'];
        yield 'boolean segment' => [[true], 'Field path segments must be strings or integers.'];
        yield 'float segment' => [[1.0], 'Field path segments must be strings or integers.'];
        yield 'array segment' => [[[]], 'Field path segments must be strings or integers.'];
        yield 'object segment' => [[new \stdClass()], 'Field path segments must be strings or integers.'];
    }

    public function testPathRoundTripPreservesLiteralKeysAndDetachesSegmentReferences(): void
    {
        $key = 'x.y';
        $original = FieldPath::fromSegments([&$key, '*', 0, '']);
        $copy = unserialize(serialize($original));
        $key = 'changed';

        self::assertInstanceOf(FieldPath::class, $copy);
        foreach ([$original, $copy] as $path) {
            self::assertSame(['x.y', '*', '0', ''], $path->segments);
            self::assertSame('x\\.y.\\*.0.', $path->value);
        }
    }

    #[DataProvider('malformedViolations')]
    public function testMalformedViolationCannotBeRestored(array $data, string $message): void
    {
        $violation = (new ReflectionClass(Violation::class))->newInstanceWithoutConstructor();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $violation->__unserialize($data);
    }

    public static function malformedViolations(): iterable
    {
        $path = FieldPath::fromString('x');
        $shape = 'Invalid serialized violation.';
        yield 'extra member' => [[$path, 'failure', [], true], $shape];
        yield 'associative extras' => [[0 => $path, 1 => 'failure', 2 => [], 'extra' => true], $shape];
        yield 'wrong path' => [['x', 'failure', []], $shape];
        yield 'wrong identifier type' => [[$path, 1, []], $shape];
        yield 'wrong parameters type' => [[$path, 'failure', false], $shape];
        yield 'empty identifier' => [[$path, '', []], 'A violation requires a message identifier.'];
        yield 'object parameter' => [[$path, 'failure', ['secret' => new \stdClass()]],
            'Violation parameters must have identifier names and scalar or null values.'];
    }

    public function testNamedVariadicViolationsAreAnOrderedListNotAnAssociativeMap(): void
    {
        $first = new Violation(FieldPath::fromString('a'), 'first');
        $second = new Violation(FieldPath::fromString('b'), 'second');
        $third = new Violation(FieldPath::fromString('a'), 'third');
        $violations = new Violations($first, other: $second, last: $third);
        self::assertSame([$first, $second, $third], $violations->items);
        self::assertSame([$first, $second, $third], iterator_to_array($violations));
        self::assertSame(['a' => [$first, $third], 'b' => [$second]], $violations->groupByPath());
    }

    #[DataProvider('runtimeValues')]
    public function testRuntimeValuesCannotBeSerializedOrReconstructed(string $class): void
    {
        $path = FieldPath::fromString('secret');
        $value = match ($class) {
            FieldValue::class => FieldValue::present($path, 'private-field-value'),
            RuleContext::class => new RuleContext(['secret' => 'private-field-value']),
        };
        $debug = print_r($value, true);
        self::assertStringNotContainsString('private-field-value', $debug);

        try {
            serialize($value);
            self::fail('Runtime validation data was serialized.');
        } catch (LogicException $exception) {
            self::assertStringContainsString('cannot be serialized', $exception->getMessage());
        }

        $restored = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be unserialized');
        $restored->__unserialize(['secret' => 'private-field-value']);
    }

    public static function runtimeValues(): iterable
    {
        yield [FieldValue::class];
        yield [RuleContext::class];
    }

    public function testTargetDebugOutputDoesNotExposeTheObservedValue(): void
    {
        $field = FieldValue::present(FieldPath::fromString('value'), 'private-value');
        $target = new Target($field, new Required());
        $debug = print_r($target, true);
        self::assertStringContainsString('required', $debug);
        self::assertStringNotContainsString('private-value', $debug);
    }
}
