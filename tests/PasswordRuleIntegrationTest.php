<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Stdlib\ArrayPasswordBlocklist;
use Componenta\Stdlib\Exception\PasswordBlocklistException;
use Componenta\Stdlib\PasswordBlocklistInterface;
use Componenta\Stdlib\PasswordPolicy as Policy;
use Componenta\Stdlib\PasswordStrength;
use Componenta\Stdlib\PasswordStrengthEstimatorInterface;
use Componenta\Stdlib\PasswordValidationResult;
use Componenta\Stdlib\PasswordValidator;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Stdlib\PasswordViolation;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Factory\RuleFactoryFactory;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Provider\MapValidationProvider;
use Componenta\Validation\Rule\Password;
use Componenta\Validation\Rule\PasswordPolicy;
use Componenta\Validation\Rule\RuleFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class PasswordRuleIntegrationTest extends TestCase
{
    #[DataProvider('compositionCases')]
    public function testCompositionContract(mixed $value, int $min, int $flags, array $expected): void
    {
        $rule = new Password($min, $flags);
        $context = Context::currentPath('account.password');
        self::assertSame($expected === [], $rule($value));
        $result = $rule->validate($value, $context);
        if ($expected === []) {
            self::assertTrue($result);
            return;
        }

        self::assertSame($expected, $this->messages($result, 'account.password', $context));
    }

    public static function compositionCases(): iterable
    {
        $all = Password::REQUIRE_UPPER | Password::REQUIRE_LOWER | Password::REQUIRE_DIGIT | Password::REQUIRE_SPECIAL;
        yield 'empty' => ['', 8, $all, [
            [Password::TOO_SHORT_MESSAGE_ID, ['min' => 8]],
            [Password::MISSING_UPPER_MESSAGE_ID, []],
            [Password::MISSING_LOWER_MESSAGE_ID, []],
            [Password::MISSING_DIGIT_MESSAGE_ID, []],
            [Password::MISSING_SPECIAL_MESSAGE_ID, []],
        ]];
        yield 'valid' => ['Abcdef1!', 8, $all, []];
        yield 'too short' => ['Aa1!', 8, $all, [[Password::TOO_SHORT_MESSAGE_ID, ['min' => 8]]]];
        yield 'missing digit' => ['Abcdefg!', 8, $all, [[Password::MISSING_DIGIT_MESSAGE_ID, []]]];
        yield 'missing special' => ['Abcdef12', 8, $all, [[Password::MISSING_SPECIAL_MESSAGE_ID, []]]];
        yield 'upper only' => ['abc', 3, Password::REQUIRE_UPPER, [[Password::MISSING_UPPER_MESSAGE_ID, []]]];
        yield 'lower only' => ['ABC', 3, Password::REQUIRE_LOWER, [[Password::MISSING_LOWER_MESSAGE_ID, []]]];
        yield 'no flags' => ['abc', 3, 0, []];
        yield 'ignored unknown flag' => ['', 0, 16, []];
        yield 'legacy space' => ['Abcdef1 ', 8, $all, []];
        yield 'legacy NUL' => ["Abcdef1\0", 8, $all, []];
        yield 'non-string' => [123, 8, $all, [[Password::NOT_STRING_MESSAGE_ID, ['type' => 'int']]]];
        yield 'null' => [null, 8, $all, [[Password::NOT_STRING_MESSAGE_ID, ['type' => 'null']]]];
    }

    public function testLegacyConfirmationRemainsContextualAndStrict(): void
    {
        $rule = (new RuleFactory())->createRule('password:1,digit,repeat');
        self::assertInstanceOf(Password::class, $rule);
        self::assertTrue($rule('1'));
        foreach ([[], ['repeat' => 1], ['repeat' => '2']] as $data) {
            $context = Context::validationData($data)->withCurrentPath('password');
            self::assertSame([
                [Password::NOT_CONFIRMED_MESSAGE_ID, ['confirmation' => 'repeat']],
            ], $this->messages($rule->validate('1', $context), 'password', $context));
        }
        self::assertTrue($rule->validate('1', Context::validationData(['repeat' => '1'])));
        $context = Context::validationData(['repeat' => 'x'])->withCurrentPath('password');
        self::assertSame([
            [Password::MISSING_DIGIT_MESSAGE_ID, []],
            [Password::NOT_CONFIRMED_MESSAGE_ID, ['confirmation' => 'repeat']],
        ], $this->messages($rule->validate('a', $context), 'password', $context));
        self::assertSame([
            [Password::NOT_STRING_MESSAGE_ID, ['type' => 'int']],
        ], $this->messages($rule->validate(1, $context), 'password', $context));
    }

    public function testModernPolicyUsesActualPasswordValidatorWithoutCompositionRequirements(): void
    {
        $blocked = 'a compromised password';
        $validator = new PasswordValidator(new ArrayPasswordBlocklist([$blocked]), new Policy(8, 32, 64));
        $rule = new PasswordPolicy($validator);
        $context = Context::currentPath('account.password');
        self::assertTrue($rule('abcdefghijklmnop'));
        self::assertTrue($rule->validate('abcdefghijklmnop', $context));
        foreach ([
            [$blocked, PasswordViolation::Blocklisted],
            ['short', PasswordViolation::TooShort],
            [str_repeat('a', 33), PasswordViolation::TooLong],
            [str_repeat('🙂', 17), PasswordViolation::TooManyBytes],
            ["\xff", PasswordViolation::InvalidEncoding],
            ["abc\0defgh", PasswordViolation::ContainsNullByte],
        ] as [$value, $reason]) {
            self::assertFalse($rule($value));
            self::assertSame([['validation.password_policy.' . $reason->value, []]],
                $this->messages($rule->validate($value, $context), 'account.password', $context));
        }
    }

    public function testConfiguredStrengthThresholdIsEnforced(): void
    {
        $estimator = new class implements PasswordStrengthEstimatorInterface {
            public function estimate(string $password, array $context = []): PasswordStrength
            {
                return PasswordStrength::Weak;
            }
        };
        $rule = new PasswordPolicy(new PasswordValidator(
            new ArrayPasswordBlocklist([]),
            new Policy(minimumStrength: PasswordStrength::Strong),
            $estimator,
        ));
        $context = Context::currentPath('password');
        self::assertFalse($rule('long-enough-password'));
        self::assertSame([['validation.password_policy.insufficient_strength', []]],
            $this->messages($rule->validate('long-enough-password', $context), 'password', $context));
    }

    public function testModernPolicyNeverPassesOtherFieldsOrCoercesNonStrings(): void
    {
        $validator = $this->createMock(PasswordValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with('exact value ', [])
            ->willReturn(new PasswordValidationResult([]));
        $rule = new PasswordPolicy($validator);
        $context = Context::validationData(['private' => 'other value'])->withCurrentPath('password');

        self::assertFalse($rule(123));
        self::assertSame([[PasswordPolicy::NOT_STRING_MESSAGE_ID, ['type' => 'int']]],
            $this->messages($rule->validate(123, $context), 'password', $context));
        self::assertTrue($rule->validate('exact value ', $context));
    }

    public function testModernPolicyPreservesOrderedViolationsAndLocalizesEveryCase(): void
    {
        $violations = PasswordViolation::cases();
        $validator = $this->createStub(PasswordValidatorInterface::class);
        $validator->method('validate')->willReturn(new PasswordValidationResult($violations, PasswordStrength::Weak));
        $rule = new PasswordPolicy($validator);
        $dictionary = Dictionary::loadAll();
        self::assertSame($dictionary['es_ES'], Dictionary::load(['es_US'])['es_US']);
        $formatter = new MessageFormatter($dictionary);

        foreach (array_keys($dictionary) as $locale) {
            $context = Context::locale($locale)->withCurrentPath('password')->withMessageFormatter($formatter);
            $result = $rule->validate('secret', $context);
            $expected = array_map(static fn (PasswordViolation $v): array => ['validation.password_policy.' . $v->value, []], $violations);
            self::assertSame($expected, $this->messages($result, 'password', $context));
            $formatted = $result->toArray()['password'];
            self::assertCount(count($violations), $formatted);
            foreach ($formatted as $message) {
                self::assertNotSame('', $message);
                self::assertStringNotContainsString('secret', $message);
            }
        }
    }

    public function testProviderFailureIsNotConvertedIntoValidationResult(): void
    {
        $blocklist = new class implements PasswordBlocklistInterface {
            public function contains(string $password): bool
            {
                throw new \RuntimeException('unavailable');
            }
        };
        $rule = new PasswordPolicy(new PasswordValidator($blocklist));

        $this->expectException(PasswordBlocklistException::class);
        $rule->validate('long-enough-password', new Context());
    }

    public function testModernPolicyIsNotRegisteredWithoutAnExplicitValidator(): void
    {
        $factory = new RuleFactory();
        self::assertFalse($factory->has('password_policy'));
        $this->expectException(InvalidArgumentException::class);
        $factory->createRule('password_policy');
    }

    public function testModernPolicyRejectsStringParameters(): void
    {
        $factory = new RuleFactory(passwordValidator: new PasswordValidator(new ArrayPasswordBlocklist([])));
        $this->expectException(InvalidArgumentException::class);
        $factory->createRule('password_policy:8');
    }

    public function testModernPolicyFactoryAndAttributeIntegration(): void
    {
        $service = new PasswordValidator(new ArrayPasswordBlocklist(['forbidden password']));
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === PasswordValidatorInterface::class);
        $container->expects(self::once())->method('get')->with(PasswordValidatorInterface::class)->willReturn($service);
        $factory = (new RuleFactoryFactory())($container);
        self::assertInstanceOf(PasswordPolicy::class, $factory->createRule('password_policy'));
        $validators = new ValidatorFactory($container, $factory);
        $providers = [
            new AttributeValidationProvider($validators, $factory),
            new MapValidationProvider([
                ModernPasswordDto::class => ['password' => 'password_policy|confirmed:repeat'],
            ], $validators, $factory),
        ];
        foreach ($providers as $provider) {
            $validator = $provider->provide(ModernPasswordDto::class);
            self::assertNotNull($validator);
            self::assertTrue($validator->validate(['password' => 'a long good password', 'repeat' => 'a long good password']));
            $result = $validator->validate(['password' => 'forbidden password', 'repeat' => 'forbidden password']);
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
            self::assertSame(['password' => 'Choose a password that is not common, expected or compromised.'], $result->toArray());
            $result = $validator->validate(['password' => 'a long good password', 'repeat' => 'not the same']);
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
            self::assertSame(['password' => 'The value does not match repeat.'], $result->toArray());
        }
    }

    public function testInvalidContainerServiceFailsRatherThanDisablingPolicy(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === PasswordValidatorInterface::class);
        $container->method('get')->willReturn(null);
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactoryFactory())($container);
    }

    private function messages(
        true|ErrorMessageCollectorInterface $result,
        string $path,
        \Componenta\Validation\ContextInterface $context,
    ): array {
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        $entry = $result->get($path);
        $entries = $entry instanceof ErrorMessageCollectorInterface ? iterator_to_array($entry, false) : [$entry];
        $messages = [];
        foreach ($entries as $error) {
            self::assertInstanceOf(ErrorMessage::class, $error);
            self::assertSame($context, $error->context);
            $messages[] = [$error->messageId, $error->placeholders];
        }
        return $messages;
    }
}

final class ModernPasswordDto
{
    #[Validate('password_policy|confirmed:repeat')]
    public string $password;
}
