<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\After;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Confirmed;
use Componenta\Validation\Rule\Equals;
use Componenta\Validation\Rule\ExcludeIf;
use Componenta\Validation\Rule\Filled;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\NotEquals;
use Componenta\Validation\Rule\ProhibitedIf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RequiredIf;
use Componenta\Validation\Rule\RequiredWith;
use Componenta\Validation\Rule\RequiredWithout;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class CrossFieldResolutionTest extends TestCase
{
    public function testConfirmationUsesSameArrayItemAndIsOrderIndependent(): void
    {
        $validator = new Validator(['items.*.confirmation' => new Confirmed('items.*.password')]);
        self::assertTrue($validator->validate(['items' => [
            ['confirmation' => 'one', 'password' => 'one'],
            ['password' => 'two', 'confirmation' => 'two'],
        ]]));
        $errors = $validator->validate(['items' => [
            ['confirmation' => 'two', 'password' => 'one'],
            ['password' => null],
            ['confirmation' => null],
        ]]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertSame(['items.0.confirmation', 'items.2.confirmation', 'items.1.confirmation'], array_keys($errors->toArray()));
    }

    public function testAbsentReferenceDoesNotEqualExplicitNull(): void
    {
        foreach ([new RequiredIf('profile.state', null), new When('profile.state:null', new Required())] as $rule) {
            $validator = new Validator(['name' => $rule]);
            self::assertTrue($validator->validate(['profile' => []]));
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['profile' => ['state' => null]]));
            self::assertTrue($validator->validate(['profile' => ['state' => null], 'name' => 'present']));
        }
        $validator = new Validator(['name' => new ProhibitedIf('profile.state', null)]);
        self::assertTrue($validator->validate(['profile' => [], 'name' => 'present']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['profile' => ['state' => null], 'name' => 'present']));
        $validator = new Validator(['name' => new AllOf(new ExcludeIf('profile.state', null), new Required())]);
        self::assertTrue($validator->validate(['profile' => ['state' => null]]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['profile' => []]));
    }

    public function testEqualityRequiresBothFieldsToExist(): void
    {
        $equal = new Validator(['value' => new Equals('other')]);
        self::assertTrue($equal->validate(['value' => null, 'other' => null]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $equal->validate(['value' => null]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $equal->validate(['other' => null]));
        $different = new Validator(['value' => new NotEquals('other')]);
        self::assertTrue($different->validate(['value' => 1, 'other' => 2]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $different->validate(['value' => 1]));
    }

    public function testFilledDistinguishesAbsenceNullAndFalse(): void
    {
        $validator = new Validator(['value' => new Filled()]);
        self::assertTrue($validator->validate([]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => null]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['value' => ' ']));
        self::assertTrue($validator->validate(['value' => false]));
        self::assertTrue($validator->validate(['value' => 0]));
    }

    public function testNestedConditionalAndComparisonRulesResolveTheSamePath(): void
    {
        $validator = new Validator([
            'items.*.end' => new GreaterThan('items.*.start'),
            'items.*.note' => new RequiredWith('items.*.active'),
            'items.*.fallback' => new RequiredWithout('items.*.active'),
        ]);
        self::assertTrue($validator->validate(['items' => [
            ['start' => 1, 'end' => 2, 'active' => false, 'note' => 'present'],
            ['start' => 1, 'end' => 2, 'fallback' => 'present'],
        ]]));
        $errors = $validator->validate(['items' => [
            ['start' => 2, 'end' => 1, 'active' => false],
            ['start' => 1, 'end' => 2],
        ]]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertSame(['items.0.end', 'items.0.note', 'items.1.fallback'], array_keys($errors->toArray()));
        $dates = new Validator(['items.*.end' => new After('field:items.*.start')]);
        self::assertTrue($dates->validate(['items' => [['start' => '2030-01-01', 'end' => '2030-01-02']]]));
    }
}
