<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorViolationsContractTest extends TestCase
{
    public function testValidatorPreservesGlobalEvaluationOrderAndRepeatedPaths(): void
    {
        $maximum = (string) PHP_INT_MAX;
        $first = new Violation(FieldPath::fromString($maximum), 'first');
        $second = new Violation(FieldPath::fromString('other'), 'second');
        $third = new Violation(FieldPath::fromString($maximum), 'third');
        $fourth = new Violation(FieldPath::fromString('0'), 'fourth');
        $rule = new class(new Violations($first, $second, $third)) implements RuleInterface {
            public string $name { get => 'custom'; }
            public function __construct(private Violations $result) {}
            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                return $this->result;
            }
        };
        $otherRule = new \Componenta\Validation\Rule\Callback(static fn (): Violations => new Violations($fourth));
        $result = (new Validator(['field' => $rule, 'next' => $otherRule]))->validate(['field' => 'bad', 'next' => 'bad']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([$first, $second, $third, $fourth], $result->items);
        self::assertSame([PHP_INT_MAX => [$first, $third], 'other' => [$second], 0 => [$fourth]], $result->groupByPath());
        $formatter = new MessageFormatter(new Dictionary(['en_US' => ['first' => 'First', 'second' => 'Second', 'third' => 'Third', 'fourth' => 'Fourth']]));
        self::assertSame([PHP_INT_MAX => ['First', 'Third'], 'other' => ['Second'], 0 => ['Fourth']], $formatter->formatAll($result, 'en_US'));
    }

    public function testValidatorKeepsEveryViolationFromALargeComposition(): void
    {
        $large = new Validator(['field' => new AllOf(...array_fill(0, 1000, new Required()))]);
        $errors = $large->validate([]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertCount(1000, $errors);
        self::assertSame(array_fill(0, 1000, Required::REQUIRED_MESSAGE_ID), array_map(static fn (Violation $v) => $v->messageId, $errors->items));
        self::assertSame(['field' => array_fill(0, 1000, 'This field is required.')], RuleHarness::messages($errors));
    }
}
