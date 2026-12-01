<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\Accepted;
use Componenta\Validation\Rule\NotIn;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ConsentAndMembershipRuleTest extends TestCase
{
    public function testDeclarativeConsentRequiresExplicitAcceptance(): void
    {
        $rule = (new RuleFactory())->createRule('accepted');
        self::assertInstanceOf(Accepted::class, $rule);
        $validator = new Validator(['profile.terms' => $rule]);

        foreach ([true, 1, '1', 'true', 'ON', 'Yes'] as $value) {
            self::assertTrue($rule($value));
            self::assertTrue($validator->validate(['profile' => ['terms' => $value]]));
        }

        $invalid = [[]];
        $formatter = MessageFormatter::fromDefaults();
        foreach ([false, 0, 1.0, '', ' yes', 'no', [], null] as $value) {
            self::assertFalse($rule($value));
            $invalid[] = ['profile' => ['terms' => $value]];
        }
        foreach ($invalid as $input) {
            $errors = $validator->validate($input);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertCount(1, $errors);
            self::assertSame('profile.terms', $errors->items[0]->path->value);
            self::assertSame(Accepted::NOT_ACCEPTED_MESSAGE_ID, $errors->items[0]->messageId);
            self::assertSame(['profile.terms' => ['The value must be accepted.']], $formatter->formatAll($errors, 'en_US'));
        }
    }

    public function testForbiddenValuesRetainStrictTypeAndReportTheMatchedField(): void
    {
        $rule = new NotIn([1, true, false, null, 'admin', []]);
        $validator = new Validator(['role' => $rule]);
        $formatter = MessageFormatter::fromDefaults();

        self::assertTrue($validator->validate(['role' => '1']));
        self::assertFalse((new NotIn([1], strict: false))('1'));

        foreach ([[], ['role' => 1], ['role' => null], ['role' => 'admin']] as $input) {
            $errors = $validator->validate($input);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertCount(1, $errors);
            $message = $errors->items[0];
            self::assertSame('role', $message->path->value);
            self::assertSame(NotIn::NOT_IN_MESSAGE_ID, $message->messageId);
            self::assertSame(['values' => '1, true, false, null, admin, array'], $message->parameters);
            self::assertSame(
                ['role' => ['The value must not be one of: 1, true, false, null, admin, array.']],
                $formatter->formatAll($errors, 'en_US'),
            );
        }
    }
}
