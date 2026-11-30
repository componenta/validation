<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Conditions;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\When;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Sequential;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExcludeIfTest extends TestCase
{
    #[DataProvider('declarations')]
    public function testExcludesTheWrappedGroupWithoutRemovingInput(RuleInterface $rule): void
    {
        $validator = new Validator(['title' => $rule]);

        self::assertTrue($validator->validate(['is_draft' => true], new ValidationOptions(stopOnFirstFailure: true)));
        foreach ([false, 'true'] as $inactive) {
            $errors = $validator->validate(['is_draft' => $inactive]);
            self::assertInstanceOf(Violations::class, $errors);
            self::assertSame(['title'], array_keys($errors->groupByPath()));
            self::assertSame('validation.required', $errors->groupByPath()['title'][0]->messageId);
        }
        self::assertTrue($validator->validate(['is_draft' => true]));
        self::assertTrue($validator->validate(['is_draft' => false, 'title' => 'Present']));
    }

    public static function declarations(): iterable
    {
        yield 'wrapped required' => [new When(Conditions::not(Conditions::equals('is_draft', true)), new Required())];
        yield 'wrapped all of' => [new When(Conditions::not(Conditions::equals('is_draft', true)), new AllOf(new Required()))];
        yield 'wrapped one of' => [new When(Conditions::not(Conditions::equals('is_draft', true)), new OneOf(new Required()))];
        yield 'wrapped sequential' => [new When(Conditions::not(Conditions::equals('is_draft', true)), new Sequential(new Required()))];
        yield 'named factory' => [(new RuleFactory())->createNamed('exclude_if', ['is_draft', true, new Required()])];
        yield 'typed wrapped required' => [(new RuleFactory())->createRule('exclude_if("is_draft",true,required)')];
        yield 'typed wrapped conjunction' => [(new RuleFactory())->createRule('exclude_if("is_draft",true,allof(required))')];
        yield 'typed wrapped alternative' => [(new RuleFactory())->createRule('exclude_if("is_draft",true,oneof(required))')];
        yield 'typed wrapped sequence' => [(new RuleFactory())->createRule('exclude_if("is_draft",true,sequential(required))')];
    }

    #[DataProvider('composites')]
    public function testExcludedRulesAreNotInvokedAndOtherExceptionsAreUnchanged(string $composite): void
    {
        $failure = new \RuntimeException('The ordinary rule failed.');
        $constraint = new class ($failure) implements RuleInterface {
            public string $name = 'throwing';
            public int $calls = 0;

            public function __construct(private \RuntimeException $failure) {}

            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                ++$this->calls;
                throw $this->failure;
            }
        };
        $validator = new Validator(['title' => new When(Conditions::not(Conditions::equals('is_draft', true)), new $composite($constraint))]);

        self::assertTrue($validator->validate(['is_draft' => true]));
        self::assertSame(0, $constraint->calls);
        try {
            $validator->validate(['is_draft' => false]);
            self::fail('The exception from an active rule must propagate.');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
        self::assertSame(1, $constraint->calls);
        self::assertTrue($validator->validate(['is_draft' => true]));
        self::assertSame(1, $constraint->calls);
    }

    public static function composites(): iterable
    {
        yield 'all of' => [AllOf::class];
        yield 'one of' => [OneOf::class];
        yield 'sequential' => [Sequential::class];
    }
}
