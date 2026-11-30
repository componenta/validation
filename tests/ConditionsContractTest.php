<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ConditionsContractTest extends TestCase
{
    public function testEqualsSnapshotsConfiguredArraysAndBindsWildcardReferences(): void
    {
        $value = 7;
        $condition = Conditions::equals('items.*.a\.b', ['value' => &$value]);
        $value = 9;
        $context = new RuleContext(['items' => [['a.b' => ['value' => 7]], ['a.b' => ['value' => 9]]]]);
        self::assertTrue($condition(FieldValue::missing(FieldPath::fromString('items.0.check')), $context));
        self::assertFalse($condition(FieldValue::missing(FieldPath::fromString('items.1.check')), $context));

        $null = Conditions::equals('state', null);
        $field = FieldValue::missing(FieldPath::fromString('value'));
        self::assertFalse($null($field, new RuleContext()));
        self::assertTrue($null($field, new RuleContext(['state' => null])));
        self::assertFalse($null($field, new RuleContext(['state' => false])));
    }

    public function testNotIsStrictAndInvokesItsConditionExactlyOnce(): void
    {
        $calls = 0;
        $field = FieldValue::present(FieldPath::fromString('x'), 0);
        $context = new RuleContext();
        $condition = Conditions::not(static function (FieldValue $f, RuleContext $c) use (&$calls, $field, $context): bool {
            self::assertSame($field, $f);
            self::assertSame($context, $c);
            return ++$calls === 1;
        });
        self::assertSame(0, $calls);
        self::assertFalse($condition($field, $context));
        self::assertTrue($condition($field, $context));
        self::assertSame(2, $calls);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Validation condition must return bool.');
        (Conditions::not(static fn () => 1))($field, $context);
    }

    #[DataProvider('presenceConditions')]
    public function testAllRelatedReferencesAreValidatedBeforeReturningACondition(string $method): void
    {
        $condition = Conditions::$method('items.*.a', 'items.0.a');
        $field = FieldValue::missing(FieldPath::fromString('items.0.value'));
        $context = new RuleContext(['items' => [['a' => true]]]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Related fields must resolve to distinct other fields.');
        (new When($condition, new Required()))->validate($field, $context);
    }

    #[DataProvider('presenceConditions')]
    public function testEmptyAndMalformedPresenceConditionsFailAtConstruction(string $method): void
    {
        foreach ([[], ['a', 'a'], ['a', 'bad*key'], ['']] as $fields) {
            try {
                Conditions::$method(...$fields);
                self::fail('Invalid related fields were accepted.');
            } catch (InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public static function presenceConditions(): iterable
    {
        yield ['anyFilled'];
        yield ['allFilled'];
    }
}
