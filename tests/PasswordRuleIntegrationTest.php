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
use Componenta\Validation\Rule\RuleFactory;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class PasswordRuleIntegrationTest extends TestCase
{
    public function testModernPolicyUsesActualPasswordValidatorWithoutCompositionRequirements(): void
    {
        $blocked = 'a compromised password';
        $validator = new PasswordValidator(new ArrayPasswordBlocklist([$blocked]), new Policy(8, 32, 64));
        $rule = new Password($validator);
        $context = Context::currentPath('account.password');
        self::assertTrue($rule('abcdefghijklmnop'));
        self::assertTrue(RuleHarness::validate($rule, 'abcdefghijklmnop', $context));
        foreach ([
            [$blocked, PasswordViolation::Blocklisted],
            ['short', PasswordViolation::TooShort],
            [str_repeat('a', 33), PasswordViolation::TooLong],
            [str_repeat('🙂', 17), PasswordViolation::TooManyBytes],
            ["\xff", PasswordViolation::InvalidEncoding],
            ["abc\0defgh", PasswordViolation::ContainsNullByte],
        ] as [$value, $reason]) {
            self::assertFalse($rule($value));
            self::assertSame([['validation.password.' . $reason->value, []]],
                $this->messages(RuleHarness::validate($rule, $value, $context), 'account.password', $context));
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
        $rule = new Password(new PasswordValidator(
            new ArrayPasswordBlocklist([]),
            new Policy(minimumStrength: PasswordStrength::Strong),
            $estimator,
        ));
        $context = Context::currentPath('password');
        self::assertFalse($rule('long-enough-password'));
        self::assertSame([['validation.password.insufficient_strength', []]],
            $this->messages(RuleHarness::validate($rule, 'long-enough-password', $context), 'password', $context));
    }

    public function testModernPolicyNeverPassesOtherFieldsOrCoercesNonStrings(): void
    {
        $validator = $this->createMock(PasswordValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with('exact value ', [])
            ->willReturn(new PasswordValidationResult([]));
        $rule = new Password($validator);
        $context = Context::validationData(['private' => 'other value'])->withCurrentPath('password');

        self::assertFalse($rule(123));
        self::assertFalse($rule(null));
        self::assertFalse($rule([]));
        self::assertSame([[Password::NOT_STRING_MESSAGE_ID, ['type' => 'int']]],
            $this->messages(RuleHarness::validate($rule, 123, $context), 'password', $context));
        self::assertTrue(RuleHarness::validate($rule, 'exact value ', $context));
    }

    public function testModernPolicyPreservesOrderedViolationsAndLocalizesEveryCase(): void
    {
        $violations = PasswordViolation::cases();
        $validator = $this->createStub(PasswordValidatorInterface::class);
        $validator->method('validate')->willReturn(new PasswordValidationResult($violations, PasswordStrength::Weak));
        $rule = new Password($validator);
        $dictionary = Dictionary::loadAll()->messages;
        self::assertSame(Password::getMessages(), array_intersect_key($dictionary['en_US'], Password::getMessages()));
        self::assertSame($dictionary['es_ES'], Dictionary::fromDefaults(['es_US'])->messages['es_US']);
        $formatter = new MessageFormatter(new Dictionary($dictionary));

        foreach (array_keys($dictionary) as $locale) {
            self::assertSame(count(Password::getMessages()), count(array_filter(array_keys($dictionary[$locale]), static fn (string $id): bool => str_starts_with($id, 'validation.password.'))));
            $context = Context::locale($locale)->withCurrentPath('password')->withMessageFormatter($formatter);
            $result = RuleHarness::validate($rule, 'secret', $context);
            $expected = array_map(static fn (PasswordViolation $v): array => [match ($v->name) {
                'TooShort' => Password::TOO_SHORT_MESSAGE_ID,
                'TooLong' => Password::TOO_LONG_MESSAGE_ID,
                'TooManyBytes' => Password::TOO_MANY_BYTES_MESSAGE_ID,
                'InvalidEncoding' => Password::INVALID_ENCODING_MESSAGE_ID,
                'ContainsNullByte' => Password::CONTAINS_NULL_BYTE_MESSAGE_ID,
                'Blocklisted' => Password::BLOCKLISTED_MESSAGE_ID,
                'InsufficientStrength' => Password::INSUFFICIENT_STRENGTH_MESSAGE_ID,
                default => Password::INVALID_PASSWORD_MESSAGE_ID,
            }, []], $violations);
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
        $rule = new Password(new PasswordValidator($blocklist));

        $this->expectException(PasswordBlocklistException::class);
        RuleHarness::validate($rule, 'long-enough-password', new Context());
    }

    public function testModernPolicyIsNotRegisteredWithoutAnExplicitValidator(): void
    {
        $factory = new RuleFactory();
        self::assertFalse($factory->has('password'));
        $this->expectException(InvalidArgumentException::class);
        $factory->createRule('password');
    }

    public function testOldParameterizedGrammarAndIntermediateAliasAreRejected(): void
    {
        $factory = new RuleFactory(passwordValidator: new PasswordValidator(new ArrayPasswordBlocklist([])));
        self::assertTrue($factory->has('password'));
        self::assertFalse($factory->has('password_policy'));

        foreach (['password:8', 'password:8,all,repeat', 'password_policy'] as $definition) {
            try {
                $factory->createRule($definition);
                self::fail('Removed password syntax was accepted: ' . $definition);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testModernPolicyFactoryAndAttributeIntegration(): void
    {
        $service = new PasswordValidator(new ArrayPasswordBlocklist(['forbidden password']));
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === PasswordValidatorInterface::class);
        $container->expects(self::once())->method('get')->with(PasswordValidatorInterface::class)->willReturn($service);
        $factory = (new RuleFactoryFactory())($container);
        self::assertInstanceOf(Password::class, $factory->createRule('password'));
        $validators = new ValidatorFactory($container, $factory);
        $providers = [
            new AttributeValidationProvider($validators, $factory),
            new MapValidationProvider([
                ModernPasswordDto::class => ['password' => 'password|confirmed:repeat'],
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
            self::assertSame($path, (string) $error->violation->path);
            $messages[] = [$error->messageId, $error->placeholders];
        }
        return $messages;
    }
}

final class ModernPasswordDto
{
    #[Validate('password|confirmed:repeat')]
    public string $password;
}
