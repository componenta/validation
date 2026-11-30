<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Attribute\WhenCallback;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\IsInt;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class WhenCallbackAttributeTest extends TestCase
{
    public function testConditionRunsOnlyDuringValidationAndReceivesTheCurrentFieldAndValue(): void
    {
        $calls = [];
        $attribute = new WhenCallback(
            static function (\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context) use (&$calls): bool {
                $calls[] = [$field->value, (string) $field->path];

                return $field->value === null;
            },
            then: 'required',
            else: 'string',
        );
        $validator = new Validator(['note' => $attribute->buildRule(new RuleFactory())]);

        self::assertSame([], $calls);
        $errors = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.required', $errors->groupByPath()['note'][0]->messageId);
        self::assertTrue($validator->validate(['note' => 'ready']));
        self::assertSame([[null, 'note'], ['ready', 'note']], $calls);
    }

    public function testOnlyTheSelectedBranchValidatesTheCurrentValue(): void
    {
        $calls = [];
        $attribute = new WhenCallback(
            static fn (\Componenta\Validation\Field\FieldValue $field): bool => is_string($field->value),
            then: static function (\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context) use (&$calls): true|\Componenta\Validation\Error\Violations {
                $calls[] = ['then', $field->value, (string) $field->path];

                return (new Email())->validate($field, $context);
            },
            else: static function (\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context) use (&$calls): true|\Componenta\Validation\Error\Violations {
                $calls[] = ['else', $field->value, (string) $field->path];

                return (new IsInt(strict: true))->validate($field, $context);
            },
        );
        $validator = new Validator(['value' => $attribute->buildRule(new RuleFactory())]);

        self::assertSame([], $calls);
        self::assertTrue($validator->validate(['value' => 'ada@example.com']));
        self::assertTrue($validator->validate(['value' => 42]));
        $errors = $validator->validate(['value' => 'invalid']);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.email.invalid', $errors->groupByPath()['value'][0]->messageId);
        $errors = $validator->validate(['value' => 4.2]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.is_int.not_int', $errors->groupByPath()['value'][0]->messageId);
        self::assertSame([
            ['then', 'ada@example.com', 'value'],
            ['else', 42, 'value'],
            ['then', 'invalid', 'value'],
            ['else', 4.2, 'value'],
        ], $calls);
    }

    public function testBranchCallbackMustReturnAValidationResult(): void
    {
        $attribute = new WhenCallback(
            static fn (): bool => true,
            then: static fn (): bool => false,
        );
        $validator = new Validator(['value' => $attribute->buildRule(new RuleFactory())]);

        $this->expectException(\TypeError::class);
        $validator->validate(['value' => 'invalid']);
    }

    #[RequiresPhp('>=8.5.0')]
    public function testNativeClosureAndFirstClassFunctionUseTheCurrentValidationData(): void
    {
        require_once __DIR__ . '/Fixtures/NativeWhenCallbacks.inc';
        $validator = $this->provide(NativeWhenCallbackDto::class);

        self::assertTrue($validator->validate([]));
        $errors = $validator->validate(['publish' => true, 'email' => 'invalid']);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(['email', 'summary'], array_keys($errors->groupByPath()));
        self::assertSame('validation.email.invalid', $errors->groupByPath()['email'][0]->messageId);
        self::assertSame('validation.required', $errors->groupByPath()['summary'][0]->messageId);
        self::assertTrue($validator->validate(['publish' => true, 'email' => 'ada@example.com', 'summary' => 'Ready']));
    }

    #[RequiresPhp('>=8.5.0')]
    public function testNativeFirstClassMethodAndStaticClosureValidateTheSelectedBranch(): void
    {
        require_once __DIR__ . '/Fixtures/NativeWhenCallbacks.inc';
        $validator = $this->provide(NativeWhenRuleCallbackDto::class);

        self::assertTrue($validator->validate(['publish' => true, 'value' => 'ada@example.com']));
        self::assertTrue($validator->validate(['value' => 42]));
        $errors = $validator->validate(['publish' => true, 'value' => 'invalid']);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.email.invalid', $errors->groupByPath()['value'][0]->messageId);
        $errors = $validator->validate(['value' => 'ada@example.com']);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.is_int.not_int', $errors->groupByPath()['value'][0]->messageId);
    }

    #[RequiresPhp('>=8.5.13')]
    public function testFirstClassTraitConditionsKeepThePrivateScopeOfEachConsumingClass(): void
    {
        require_once __DIR__ . '/Fixtures/TraitWhenCallbacks.inc';
        $required = $this->provide(TraitRequiredWhenCallbackDto::class);
        $optional = $this->provide(TraitOptionalWhenCallbackDto::class);

        $errors = $required->validate([]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.required', $errors->groupByPath()['value'][0]->messageId);
        self::assertTrue($optional->validate([]));
        self::assertTrue($required->validate(['value' => 'ready']));
    }

    /** @param class-string $class */
    private function provide(string $class): ValidatorInterface
    {
        $rules = new RuleFactory();
        $validators = new ValidatorFactory($this->createStub(ContainerInterface::class), $rules);
        $validator = (new AttributeValidationProvider($validators, $rules))->provide($class);
        self::assertNotNull($validator);

        return $validator;
    }

    public function testOmittedOrNullElseSkipsTheFalseBranch(): void
    {
        $calls = 0;
        $then = static function () use (&$calls): true {
            ++$calls;
            return true;
        };
        $factory = new RuleFactory();
        foreach ([
            new WhenCallback(static fn (): bool => false, $then),
            new WhenCallback(static fn (): bool => false, $then, null),
        ] as $attribute) {
            $validator = new Validator(['value' => $attribute->buildRule($factory)]);
            self::assertTrue($validator->validate([]));
            self::assertTrue($validator->validate(['value' => 'present']));
        }
        self::assertSame(0, $calls);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('emptyBranches')]
    public function testExplicitEmptyBranchIsAConfigurationError(string $then, ?string $else): void
    {
        $attribute = new WhenCallback(static fn (): bool => true, $then, $else);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Rule definition cannot be empty.');
        $attribute->buildRule(new RuleFactory());
    }

    public static function emptyBranches(): iterable
    {
        yield 'empty then' => ['', null];
        yield 'empty else' => ['required', ''];
        yield 'whitespace then' => [" \t", null];
        yield 'whitespace else' => ['required', " \t"];
    }
}
