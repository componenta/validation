<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Validator;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WhenTest extends TestCase
{
    public function testBooleanConditionRequiresTheFieldWhenEnabled(): void
    {
        $validator = new Validator(['value' => When::forField('enabled', true, new Required())]);

        $errors = $validator->validate(['enabled' => true]);

        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.required', $errors->groupByPath()['value'][0]->messageId);
        self::assertTrue($validator->validate(['enabled' => true, 'value' => 'present']));
        self::assertTrue($validator->validate(['enabled' => false]));
    }

    #[DataProvider('conditions')]
    public function testTypedConditionSelectsOnlyTheExpectedValueAndType(mixed $active, mixed $inactive): void
    {
        $validator = new Validator(['value' => When::forField('enabled', $active, new Required())]);

        $errors = $validator->validate(['enabled' => $active]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.required', $errors->groupByPath()['value'][0]->messageId);
        self::assertTrue($validator->validate(['enabled' => $active, 'value' => 'present']));
        self::assertTrue($validator->validate(['enabled' => $inactive]));
    }

    public static function conditions(): iterable
    {
        yield 'false' => [false, 'false'];
        yield 'null' => [null, 'null'];
        yield 'zero' => [0, false];
        yield 'integer and float remain distinct' => [1, 1.0];
        yield 'negative integer' => [-2, '-2'];
        yield 'decimal' => [1.5, '1.5'];
        yield 'exponent' => [100.0, 100];
        yield 'boolean and integer remain distinct' => [true, 1];
        yield 'numeric string remains a string' => ['001', 1];
        yield 'boolean-looking string remains a string' => ['true', true];
        yield 'null-looking string remains a string' => ['null', null];
        yield 'ordinary string remains case sensitive' => ['published', 'Published'];
        yield 'string containing colons' => ['token:a:b', 'token'];
    }

    #[DataProvider('explicitElseDeclarations')]
    public function testExplicitElseRuleValidatesTheFalseBranch(string $declaration): void
    {
        $rule = match ($declaration) {
            'direct' => When::forField('enabled', true, new Required(), new Email()),
            'callback' => new When(static fn (): bool => false, new Required(), new Email()),
            'factory' => (new RuleFactory())->createRule('when("enabled",true,required,email)'),
        };
        $validator = new Validator(['value' => $rule]);

        if ($declaration !== 'callback') {
            self::assertTrue($validator->validate(['enabled' => true, 'value' => 'present']));
        }
        self::assertTrue($validator->validate(['enabled' => false, 'value' => 'a@example.com']));
        $errors = $validator->validate(['enabled' => false, 'value' => 'present']);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.email.invalid', $errors->groupByPath()['value'][0]->messageId);
        self::assertTrue($validator->validate(['enabled' => false, 'value' => 'a@example.com']));
    }

    public static function explicitElseDeclarations(): iterable
    {
        yield 'direct rules' => ['direct'];
        yield 'callback condition' => ['callback'];
        yield 'string rule' => ['factory'];
    }

    #[DataProvider('conditions')]
    public function testAttributeUsesExactlyTheSuppliedConditionType(mixed $active, mixed $inactive): void
    {
        $attribute = new \Componenta\Validation\Attribute\When('enabled', $active, 'required');
        $validator = new Validator(['value' => $attribute->buildRule(new RuleFactory())]);
        $result = $validator->validate(['enabled' => $active]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame('validation.required', $result->items[0]->messageId);
        self::assertTrue($validator->validate(['enabled' => $inactive]));
        self::assertTrue($validator->validate([]));
    }

    public function testAttributeSelectsBothBranchesAndRejectsAnExplicitEmptyBranch(): void
    {
        $attribute = new \Componenta\Validation\Attribute\When('enabled', 'true', 'required', 'email');
        $validator = new Validator(['value' => $attribute->buildRule(new RuleFactory())]);
        self::assertTrue($validator->validate(['enabled' => 'true', 'value' => 'present']));
        $result = $validator->validate(['enabled' => true, 'value' => 'present']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame('validation.email.invalid', $result->items[0]->messageId);
        self::assertTrue($validator->validate(['enabled' => true, 'value' => 'a@example.com']));
        $this->expectException(\InvalidArgumentException::class);
        (new \Componenta\Validation\Attribute\When('enabled', true, 'required', ''))->buildRule(new RuleFactory());
    }

    public function testStringConditionSyntaxIsNotAValidCallable(): void
    {
        $this->expectException(\TypeError::class);
        new When('enabled:true', new Required());
    }

    public function testCallbackIsEvaluatedForEveryValidationWithItsCurrentState(): void
    {
        $enabled = false;
        $validator = new Validator(['value' => new When(
            static function () use (&$enabled): bool { return $enabled; },
            new Required(),
        )]);

        self::assertTrue($validator->validate([]));
        $enabled = true;
        $errors = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame('validation.required', $errors->groupByPath()['value'][0]->messageId);
        $enabled = false;
        self::assertTrue($validator->validate([]));
    }

    public function testCallbackExceptionIsPropagatedWithoutReplacement(): void
    {
        $failure = new DomainException('condition failed');
        $validator = new Validator(['value' => new When(
            static function () use ($failure): never { throw $failure; },
            new Required(),
        )]);

        try {
            $validator->validate([]);
            self::fail('The condition exception must propagate.');
        } catch (DomainException $caught) {
            self::assertSame($failure, $caught);
        }
    }
}
