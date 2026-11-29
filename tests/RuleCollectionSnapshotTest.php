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
