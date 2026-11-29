<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\Equals;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ReflectionReference;

final class ArraySnapshotIdentityTest extends TestCase
{
    public function testReferenceFreeSharedArraysRetainNativeStrictIdentityAcrossEntryPoints(): void
    {
        $shared = [NAN];
        $data = [$shared, $shared];
        $rule = new Distinct();

        self::assertFalse($rule($data));
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('value'), $data), new RuleContext());
        self::assertInstanceOf(RuleFailure::class, $result);
        self::assertSame(Distinct::DUPLICATES_MESSAGE_ID, $result->violations[0]->messageId);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, (new Validator(['value' => $rule]))->validate(['value' => $data]));

        $selected = new Distinct('id');
        $rows = [['id' => $shared], ['id' => $shared]];
        self::assertFalse($selected($rows));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, (new Validator(['value' => $selected]))->validate(['value' => $rows]));

        $separate = [[NAN], [NAN]];
        self::assertTrue($rule($separate));
        self::assertTrue((new Validator(['value' => $rule]))->validate(['value' => $separate]));

        $equals = new Equals('other');
        self::assertTrue($equals($shared, $shared));
        self::assertTrue((new Validator(['value' => $equals]))->validate(['value' => $shared, 'other' => $shared]));
    }

    public function testDetachingReferencesDoesNotChangeKeyOrderOrUnmodifiedArrayBranches(): void
    {
        $scalar = 'original';
        $shared = [NAN];
        $nested = ['ref' => &$scalar, 'untouched' => $shared];
        $data = ['a' => &$scalar, 9 => $nested, 'b' => $shared, -2 => null];
        $field = FieldValue::present(FieldPath::fromString('value'), $data);
        $context = new RuleContext(['value' => $data]);

        $scalar = 'changed';
        foreach ([$field->value, $context->data['value']] as $snapshot) {
            self::assertSame(['a', 9, 'b', -2], array_keys($snapshot));
            self::assertSame('original', $snapshot['a']);
            self::assertSame('original', $snapshot[9]['ref']);
            self::assertNull(ReflectionReference::fromArrayElement($snapshot, 'a'));
            self::assertNull(ReflectionReference::fromArrayElement($snapshot[9], 'ref'));
            self::assertTrue($snapshot[9]['untouched'] === $snapshot['b']);
            $copy = $snapshot;
            $copy['a'] = 'external';
            $copy[9]['ref'] = 'external';
            self::assertSame('original', $snapshot['a']);
            self::assertSame('original', $snapshot[9]['ref']);
        }
        self::assertSame('changed', $data['a']);
        self::assertSame('changed', $data[9]['ref']);
    }

    public function testMaterializedSharedOneShotIteratorRetainsOneResult(): void
    {
        $calls = 0;
        $source = (static function () use (&$calls): iterable {
            ++$calls;
            yield NAN;
        })();
        $context = new RuleContext(['first' => $source, 'second' => $source]);
        self::assertSame(1, $calls);
        self::assertTrue($context->data['first'] === $context->data['second']);
        self::assertTrue((new Equals('second'))->validate($context->resolve('first'), $context));
    }

    public function testCyclicNestedReferencesStillFailBeforeSnapshotIsExposed(): void
    {
        $array = [];
        $array['cycle'] = &$array;
        $this->expectException(InvalidArgumentException::class);
        FieldValue::present(FieldPath::fromString('value'), ['wrapper' => $array]);
    }
}
