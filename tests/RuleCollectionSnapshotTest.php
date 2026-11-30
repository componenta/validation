<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\Rules;
use LogicException;
use PHPUnit\Framework\TestCase;

final class RuleCollectionSnapshotTest extends TestCase
{
    public function testSameRuleNameCanBeBoundToDifferentFieldPaths(): void
    {
        $required = new Required();
        $original = new Rules(['first' => $required]);
        $next = $original->withRule(FieldPath::fromString('user.email'), $required);
        $next = $next->withRule('items.*.email', new Email());

        self::assertSame(['first'], array_keys($original->toArray()));
        self::assertSame(['first', 'user.email', 'items.*.email'], array_keys($next->toArray()));
        self::assertSame($required, $next->get('user.email'));
        self::assertFalse($next->has('required'));
        self::assertNull($next->get('required'));
        self::assertNull($next->get('items.0.email'));
        self::assertSame($required, $next->get(FieldPath::fromString('user.email')));
        self::assertSame($next->items, iterator_to_array($next));
        self::assertCount(3, $next);
    }

    public function testWithersPreserveOrderAndExactKeyIdentity(): void
    {
        $required = new Required();
        $email = new Email();
        $rules = new Rules([0 => $required, '01' => $email, 'items.*' => $required]);
        $changed = $rules->withRule('01', $required)->withoutRule(\Componenta\Validation\Field\FieldPath::fromString('0'));
        self::assertSame(['01' => $required, 'items.*' => $required], $changed->items);
        self::assertSame([0 => $required, '01' => $email, 'items.*' => $required], $rules->items);
        self::assertNull($changed->get('0'));
        self::assertSame($required, $changed->get('items.*'));
        self::assertNull($changed->get('items.0'));
        self::assertSame($changed, $changed->withoutRule('missing'));
        self::assertSame(['replacement' => $email], $rules->withRules(['replacement' => $email])->items);
    }

    public function testReturnedArraysCannotModifyTheCollection(): void
    {
        $rule = new Required();
        $rules = new Rules(['name' => $rule]);
        $copy = $rules->toArray();
        $copy['name'] = new Email();
        self::assertSame($rule, $rules->get('name'));
        $this->expectException(\Error::class);
        $rules->items['name'] = new Email();
    }

    public function testMalformedSerializedRulesAreRejected(): void
    {
        $rules = (new \ReflectionClass(Rules::class))->newInstanceWithoutConstructor();
        $this->expectException(\InvalidArgumentException::class);
        $rules->__unserialize(['bad*path' => new Required()]);
    }

    public function testReplacingRuleInNewSnapshotDoesNotChangePreviousCollection(): void
    {
        $required = new Required();
        $email = new Email();
        $original = new Rules(['field' => $required]);
        $next = $original->withRule('field', $email);
        self::assertSame($required, $original->get('field'));
        self::assertSame($email, $next->get('field'));

        try {
            $original->__construct(['field' => $email]);
            self::fail('Reinitialized configured collection.');
        } catch (LogicException) {
            self::assertSame($required, $original->get('field'));
        }
    }
}
