<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Conditions;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\NotIn;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleConfigurationSnapshotTest extends TestCase
{
    public function testMembershipListsOwnArraySlotsAndRetainObjectIdentity(): void
    {
        $entry = 'original';
        $object = new \stdClass();
        $values = ['literal', ['nested' => &$entry], $object];
        $in = new In($values);
        $notIn = new NotIn($values);
        $entry = 'changed';

        foreach (['literal', ['nested' => 'original'], $object] as $value) {
            self::assertTrue($in($value));
            self::assertFalse($notIn($value));
        }
        foreach ([['nested' => 'changed'], clone $object] as $value) {
            self::assertFalse($in($value));
            self::assertTrue($notIn($value));
        }
    }

    public function testConditionalRulesCannotBeChangedThroughReferencesInExpectedValues(): void
    {
        $state = 'original';
        $expected = ['state' => &$state];
        $path = FieldPath::fromString('field');
        $missing = FieldValue::missing($path);
        $filled = FieldValue::present($path, 'present');
        $cases = [
            [new When(Conditions::equals('other', $expected), new Required()), $missing, false],
            [new When(Conditions::equals('other', $expected), new Prohibited()), $filled, false],
            [new When(Conditions::not(Conditions::equals('other', $expected)), new Required()), $missing, true],
            [new When(Conditions::not(Conditions::equals('other', $expected)), new Prohibited()), $filled, true],
            [(new \Componenta\Validation\Rule\RuleFactory())->createNamed('exclude_if', ['other', $expected, new Required()]), $missing, true],
            [When::forField('other', $expected, new Required()), $missing, false],
        ];
        $state = 'changed';
        $matching = new RuleContext(['other' => ['state' => 'original']]);
        $nonmatching = new RuleContext(['other' => ['state' => 'changed']]);
        foreach ($cases as [$rule, $field, $success]) {
            $result = $rule->validate($field, $matching);
            $otherResult = $rule->validate($field, $nonmatching);
            if ($success) {
                self::assertTrue($result, $rule->name);
                self::assertInstanceOf(Violations::class, $otherResult, $rule->name);
            } else {
                self::assertInstanceOf(Violations::class, $result, $rule->name);
                self::assertTrue($otherResult, $rule->name);
            }
        }
    }

    public function testRecursiveConfigurationIsRejectedBeforeComparison(): void
    {
        $array = [];
        $array['self'] = &$array;
        $this->expectException(InvalidArgumentException::class);
        new In([$array]);
    }
}
