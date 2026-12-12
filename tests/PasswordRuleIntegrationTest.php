<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;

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
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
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
        $path = 'account.password';
        self::assertTrue($rule('abcdefghijklmnop'));
        self::assertTrue(RuleHarness::validate($rule, 'abcdefghijklmnop', $path));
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
                $this->messages(RuleHarness::validate($rule, $value, $path), 'account.password'));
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
        $path = 'password';
        self::assertFalse($rule('long-enough-password'));
        self::assertSame([['validation.password.insufficient_strength', []]],
            $this->messages(RuleHarness::validate($rule, 'long-enough-password', $path), 'password'));
    }

    public function testModernPolicyNeverPassesOtherFieldsOrCoercesNonStrings(): void
    {
        $validator = $this->createMock(PasswordValidatorInterface::class);
        $validator->expects(self::once())->method('validate')->with('exact value ', [])
            ->willReturn(new PasswordValidationResult([]));
        $rule = new Password($validator);
        $path = 'password';
        $data = ['private' => 'other value'];

        self::assertFalse($rule(123));
        self::assertFalse($rule(null));
        self::assertFalse($rule([]));
        self::assertSame([[Password::NOT_STRING_MESSAGE_ID, ['type' => 'int']]],
            $this->messages(RuleHarness::validate($rule, 123, $path, $data), 'password'));
        self::assertTrue(RuleHarness::validate($rule, 'exact value ', $path, $data));
    }

    public function testModernPolicyPreservesOrderedViolationsAndLocalizesEveryCase(): void
    {
        $violations = PasswordViolation::cases();
        $validator = $this->createStub(PasswordValidatorInterface::class);
        $validator->method('validate')->willReturn(new PasswordValidationResult($violations, PasswordStrength::Weak));
        $rule = new Password($validator);
        $dictionary = Dictionary::loadAll()->messages;
        $expectedIds = [
            Password::NOT_STRING_MESSAGE_ID,
            Password::TOO_SHORT_MESSAGE_ID,
            Password::TOO_LONG_MESSAGE_ID,
            Password::TOO_MANY_BYTES_MESSAGE_ID,
            Password::INVALID_ENCODING_MESSAGE_ID,
            Password::CONTAINS_NULL_BYTE_MESSAGE_ID,
            Password::BLOCKLISTED_MESSAGE_ID,
            Password::INSUFFICIENT_STRENGTH_MESSAGE_ID,
            Password::INVALID_PASSWORD_MESSAGE_ID,
        ];
        sort($expectedIds);
        self::assertSame($dictionary['es_ES'], Dictionary::fromDefaults(['es_US'])->messages['es_US']);
        $formatter = new MessageFormatter(new Dictionary($dictionary));

        foreach (array_keys($dictionary) as $locale) {
            $ids = array_values(array_filter(array_keys($dictionary[$locale]), static fn (string $id): bool => str_starts_with($id, 'validation.password.')));
            sort($ids);
            self::assertSame($expectedIds, $ids, $locale);
            $path = 'password';
            $result = RuleHarness::validate($rule, 'secret', $path);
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
            self::assertSame($expected, $this->messages($result, 'password'));
            $formatted = $formatter->formatAll($result, $locale)['password'];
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
        RuleHarness::validate($rule, 'long-enough-password');
    }

    public function testModernPolicyIsNotRegisteredWithoutAnExplicitValidator(): void
    {
        $factory = new RuleFactory();
        self::assertFalse($factory->has('password'));
        $this->expectException(InvalidArgumentException::class);
        $factory->createRule('password');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('removedPasswordDeclarations')]
    public function testOldParameterizedGrammarAndIntermediateAliasAreRejected(string $definition, string $message): void
    {
        $factory = new RuleFactory(passwordValidator: new PasswordValidator(new ArrayPasswordBlocklist([])));
        self::assertTrue($factory->has('password'));
        self::assertFalse($factory->has('password_policy'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $factory->createRule($definition);
    }

    public static function removedPasswordDeclarations(): iterable
    {
        yield ['password(8)', 'Invalid number of arguments for password.'];
        yield ['password(8,"all","repeat")', 'Invalid number of arguments for password.'];
        yield ['password_policy', 'Unknown rule: "password_policy"'];
    }

    public function testModernPolicyFactoryAndAttributeIntegration(): void
    {
        $service = new PasswordValidator(new ArrayPasswordBlocklist(['forbidden password']));
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === PasswordValidatorInterface::class);
        $container->expects(self::once())->method('get')->with(PasswordValidatorInterface::class)->willReturn($service);
        $services = new ContainerValue($container, new Config([], new Environment([])));
        $factory = (new RuleFactoryFactory())($services);
        self::assertInstanceOf(Password::class, $factory->createRule('password'));
        $validators = new ValidatorFactory($services, $factory);
        $providers = [
            new AttributeValidationProvider($validators, $factory),
            new MapValidationProvider([
                ModernPasswordDto::class => ['password' => 'password|confirmed("repeat")'],
            ], $validators, $factory),
        ];
        foreach ($providers as $provider) {
            $validator = $provider->provide(ModernPasswordDto::class);
            self::assertNotNull($validator);
            self::assertTrue($validator->validate(['password' => 'a long good password', 'repeat' => 'a long good password']));
            $result = $validator->validate(['password' => 'forbidden password', 'repeat' => 'forbidden password']);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame(['password' => ['Choose a password that is not common, expected or compromised.']], RuleHarness::messages($result));
            $result = $validator->validate(['password' => 'a long good password', 'repeat' => 'not the same']);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame(['password' => ['The value does not match repeat.']], RuleHarness::messages($result));
        }
    }

    public function testInvalidContainerServiceFailsRatherThanDisablingPolicy(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === PasswordValidatorInterface::class);
        $container->method('get')->willReturn(null);
        $this->expectException(InvalidContainerValueException::class);
        (new RuleFactoryFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    }

    private function messages(
        true|Violations $result,
        string $path,
    ): array {
        self::assertInstanceOf(Violations::class, $result);
        $messages = [];
        foreach ($result as $error) {
            self::assertInstanceOf(Violation::class, $error);
            self::assertSame($path, (string) $error->path);
            $messages[] = [$error->messageId, $error->parameters];
        }
        return $messages;
    }
}

final class ModernPasswordDto
{
    #[Validate('password|confirmed("repeat")')]
    public string $password;
}
