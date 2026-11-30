<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\Sequential;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use TypeError;

final class CallbackRuleContractTest extends TestCase
{
    public function testCallableReceivesExactFieldAndContextAndReturnsExactResult(): void
    {
        $field = FieldValue::missing(FieldPath::fromString('items.0.id'));
        $context = new RuleContext(['other' => 42]);
        $failure = new RuleFailure(new Violation($field->path, Required::REQUIRED_MESSAGE_ID));
        $calls = 0;
        $callable = new class($field, $context, $failure, $calls) {
            public function __construct(
                private readonly FieldValue $field,
                private readonly RuleContext $context,
                private readonly RuleFailure $failure,
                private int &$calls,
            ) {}

            public function check(FieldValue $field, RuleContext $context): true|RuleFailure
            {
                if ($field !== $this->field || $context !== $this->context) {
                    throw new RuntimeException('Unexpected execution arguments.');
                }
                return ++$this->calls === 1 ? $this->failure : true;
            }
        };

        $rule = new Callback([$callable, 'check']);
        self::assertSame('callback', $rule->name);
        self::assertSame(0, $calls);
        self::assertSame($failure, $rule->validate($field, $context));
        self::assertTrue($rule->validate($field, $context));
        self::assertSame(2, $calls);
    }

    public function testCallbackComposesWithoutLosingTheSharedExecutionBudget(): void
    {
        $rule = new Callback(static fn (FieldValue $field, RuleContext $context): true|RuleFailure =>
            $context->evaluate(new Required(), $field));
        $validator = new Validator(['value' => new Sequential(new Required(), $rule)], limits: new ValidationLimits(maxRuleEvaluations: 4));
        self::assertTrue($validator->validate(['value' => 'ready']));
        $result = $validator->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame(['value' => 'This field is required.'], $result->toArray());

        $this->expectException(ValidationLimitExceeded::class);
        $this->expectExceptionMessage('maxRuleEvaluations');
        $validator->withLimits(new ValidationLimits(maxRuleEvaluations: 3))->validate(['value' => 'ready']);
    }

    public function testEmptyFailureIsNotAValidationSuccess(): void
    {
        $validator = new Validator(['value' => new Callback(static fn (): RuleFailure => new RuleFailure())]);
        $result = $validator->validate(['value' => 'x'], Context::stopOnFirstFailure());
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertCount(0, $result);
    }

    #[DataProvider('invalidResults')]
    public function testInvalidCallbackReturnTypeFails(mixed $value): void
    {
        $rule = new Callback(static fn () => $value);
        $this->expectException(TypeError::class);
        $rule->validate(FieldValue::present(FieldPath::fromString('value'), 1), new RuleContext());
    }

    public static function invalidResults(): iterable
    {
        yield [false];
        yield [null];
        yield [1];
        yield ['true'];
        yield [[]];
    }

    public function testApplicationExceptionIsNotConvertedIntoAValidationFailure(): void
    {
        $failure = new RuntimeException('service unavailable');
        $rule = new Callback(static fn () => throw $failure);
        try {
            (new Validator(['value' => $rule]))->validate(['value' => 1]);
            self::fail('Application exception was swallowed.');
        } catch (RuntimeException $e) {
            self::assertSame($failure, $e);
        }
    }
}
