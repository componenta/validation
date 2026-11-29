<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Phone;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stringable;

final class SpecializedRuleIntegrationTest extends TestCase
{
    #[DataProvider('emailCases')]
    public function testEmailRulePreservesRawInputContract(mixed $value, ?string $messageId, array $placeholders = []): void
    {
        $this->assertRuleResult(new Email(), $value, $messageId, $placeholders);
    }

    public static function emailCases(): iterable
    {
        yield 'valid' => ['user@example.com', null];
        yield 'quoted local part' => ['"a@B"@example.com', null];
        yield 'address literal' => ['a@[127.0.0.1]', null];
        yield 'mixed quoted form' => ['a."b"@example.com', null];
        yield 'surrounding spaces' => [' user@example.com ', Email::INVALID_EMAIL_MESSAGE_ID];
        yield 'control characters' => ["a@example.com\r\n", Email::INVALID_EMAIL_MESSAGE_ID];
        yield 'malformed' => ['not-an-email', Email::INVALID_EMAIL_MESSAGE_ID];
        yield 'empty' => ['', Email::INVALID_EMAIL_MESSAGE_ID];
        yield 'integer' => [123, Email::NOT_STRING_MESSAGE_ID, ['type' => 'int']];
        yield 'null' => [null, Email::NOT_STRING_MESSAGE_ID, ['type' => 'null']];
        yield 'array' => [[], Email::NOT_STRING_MESSAGE_ID, ['type' => 'array']];
    }

    #[DataProvider('phoneCases')]
    public function testPhoneRulePreservesRawInputAndRegionContract(
        mixed $value,
        ?string $region,
        ?string $messageId,
        array $placeholders = [],
    ): void {
        $this->assertRuleResult(new Phone($region), $value, $messageId, $placeholders);
    }

    public static function phoneCases(): iterable
    {
        yield 'international' => ['+14155552671', null, null];
        yield 'national' => ['(415) 555-2671', 'US', null];
        yield 'explicit matching region' => ['+14155552671', 'US', null];
        yield 'lowercase matching region' => ['+14155552671', 'us', null];
        yield 'non-geographic' => ['+80012345678', null, null];
        yield 'extension' => ['+1 415 555 2671 ext 123', null, null];
        yield 'wrong region' => ['+14155552671', 'GB', Phone::INVALID_REGION_MESSAGE_ID, [
            'region' => 'GB', 'actual_region' => 'US',
        ]];
        yield 'non-geographic mismatch' => ['+80012345678', 'US', Phone::INVALID_REGION_MESSAGE_ID, [
            'region' => 'US', 'actual_region' => '001',
        ]];
        yield 'parsed but invalid' => ['+1415555', null, Phone::INVALID_PHONE_MESSAGE_ID, [
            'region' => 'international',
        ]];
        yield 'parsed but invalid with region' => ['+1415555', 'US', Phone::INVALID_PHONE_MESSAGE_ID, [
            'region' => 'US',
        ]];
        yield 'integer' => [14155552671, null, Phone::NOT_STRING_MESSAGE_ID, ['type' => 'int']];
        yield 'null' => [null, 'US', Phone::NOT_STRING_MESSAGE_ID, ['type' => 'null']];
    }

    #[DataProvider('phoneParseFailures')]
    public function testPhoneParseFailureRetainsDiagnosticPlaceholder(string $value, ?string $region): void
    {
        $rule = new Phone($region);
        $context = Context::currentPath('contact.phone');
        $result = RuleHarness::validate($rule, $value, $context);

        self::assertFalse($rule($value));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertCount(1, $result);
        $error = $result->get('contact.phone');
        self::assertInstanceOf(ErrorMessage::class, $error);
        self::assertSame(Phone::INVALID_PHONE_MESSAGE_ID, $error->messageId);
        self::assertSame('contact.phone', (string) $error->violation->path);
        self::assertSame(['region', 'error'], array_keys($error->placeholders));
        self::assertSame($region ?? 'international', $error->placeholders['region']);
        self::assertIsString($error->placeholders['error']);
        self::assertNotSame('', $error->placeholders['error']);
    }

    public static function phoneParseFailures(): iterable
    {
        yield 'unparseable' => ['not-a-phone', null];
        yield 'national number without region' => ['(415) 555-2671', null];
        yield 'empty' => ['', 'US'];
    }

    public function testStringableInputIsNotCoerced(): void
    {
        $value = new class implements Stringable {
            public function __toString(): string
            {
                throw new \LogicException('Must not convert non-string input.');
            }
        };

        foreach ([new Email(), new Phone()] as $rule) {
            self::assertFalse($rule($value));
            $result = RuleHarness::validate($rule, $value, new Context());
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
            $error = $result->get($rule->name);
            self::assertInstanceOf(ErrorMessage::class, $error);
            self::assertSame(
                $rule instanceof Email ? Email::NOT_STRING_MESSAGE_ID : Phone::NOT_STRING_MESSAGE_ID,
                $error->messageId,
            );
            self::assertSame(['type' => get_debug_type($value)], $error->placeholders);
        }
    }

    public function testRegisteredRulesAndDefaultPaths(): void
    {
        $factory = new RuleFactory();
        $email = $factory->createRule('email');
        $phone = $factory->createRule('phone:GB');

        self::assertInstanceOf(Email::class, $email);
        self::assertInstanceOf(Phone::class, $phone);
        self::assertTrue($email('user@example.com'));
        self::assertFalse($phone('+14155552671'));

        $result = RuleHarness::validate($phone, '+14155552671', new Context());
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame([
            'phone' => 'Phone number must be from GB region, but US was detected.',
        ], $result->toArray());
    }

    private function assertRuleResult(
        RuleInterface $rule,
        mixed $value,
        ?string $messageId,
        array $placeholders,
    ): void {
        $context = Context::currentPath('contact.value');
        self::assertSame($messageId === null, $rule($value));

        $result = RuleHarness::validate($rule, $value, $context);
        if ($messageId === null) {
            self::assertTrue($result);

            return;
        }

        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertCount(1, $result);
        $error = $result->get('contact.value');
        self::assertInstanceOf(ErrorMessage::class, $error);
        self::assertSame('contact.value', (string) $error->violation->path);
        self::assertSame($messageId, $error->messageId);
        self::assertSame($placeholders, $error->placeholders);
    }
}
