<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleComposer;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleComposerContractTest extends TestCase
{
    public function testCompositionRequiresAtLeastOneRule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one validation rule is required.');
        RuleComposer::all();
    }

    public function testSingleRuleKeepsIdentityRegardlessOfArgumentNames(): void
    {
        $rule = new Required();
        self::assertSame($rule, RuleComposer::all($rule));
        self::assertSame($rule, RuleComposer::all(required: $rule));
    }

    public function testVariadicNamesDoNotChangeTheOrderOrMeaningOfTheComposition(): void
    {
        $required = new Required();
        $email = new Email();
        foreach ([
            RuleComposer::all($required, $email),
            RuleComposer::all(first: $required, second: $email),
            RuleComposer::all($required, email: $email),
            RuleComposer::all(rule: $required, rules: $email),
        ] as $rule) {
            self::assertInstanceOf(AllOf::class, $rule);
            self::assertSame('all_of(required|email)', $rule->name);
            $validator = new Validator(['input' => $rule]);
            self::assertTrue($validator->validate(['input' => 'user@example.com']));
            $result = $validator->validate(['input' => '']);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([
                ['input', ['input'], 'validation.required', []],
                ['input', ['input'], 'validation.email.invalid', []],
            ], RuleHarness::metadata($result));
            $result = $validator->validate(['input' => ''], new ValidationOptions(stopOnFirstFailure: true));
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([
                ['input', ['input'], 'validation.required', []],
            ], RuleHarness::metadata($result));
        }
    }
}
