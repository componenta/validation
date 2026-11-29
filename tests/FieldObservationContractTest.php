<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Walker\Target;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FieldObservationContractTest extends TestCase
{
    public function testPresentFieldSnapshotsNestedArrayReferencesButBorrowsObjects(): void
    {
        $value = 'original';
        $object = new \stdClass();
        $iterator = (static function (): iterable {
            throw new \LogicException('A standalone field must not consume nested iterators.');
            yield 1;
        })();
        $field = FieldValue::present(FieldPath::fromString('data'), [
            'nested' => ['value' => &$value],
            'object' => $object,
            'iterator' => $iterator,
        ]);
        $value = 'changed';

        self::assertTrue($field->present);
        self::assertSame('original', $field->value['nested']['value']);
        self::assertSame($object, $field->value['object']);
        self::assertSame($iterator, $field->value['iterator']);
        $copy = $field->value;
        $copy['nested']['value'] = 'modified';
        self::assertSame('original', $field->value['nested']['value']);
    }

    public function testRecursiveArrayCannotBecomeAnImmutableObservation(): void
    {
        $array = [];
        $array['self'] = &$array;
        $this->expectException(InvalidArgumentException::class);
        FieldValue::present(FieldPath::fromString('data'), $array);
    }

    public function testTargetDerivesEveryFieldPropertyFromOneObservation(): void
    {
        $path = FieldPath::fromSegments(['literal.dot', '*']);
        $rule = new Required();
        $present = FieldValue::present($path, null);
        $target = new Target($present, $rule);
        self::assertSame($present, $target->fieldValue);
        self::assertSame($rule, $target->rule);
        self::assertSame('*', $target->field);
        self::assertSame((string) $path, $target->path);
        self::assertTrue($target->present);
        self::assertNull($target->value);

        $missing = new Target(FieldValue::missing($path), null);
        self::assertFalse($missing->present);
        self::assertNull($missing->value);
        self::assertNull($missing->rule);
        self::assertSame((string) $path, $missing->path);
    }
}
