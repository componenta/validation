<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use Componenta\Validation\Walker\TraversalBudgetInterface;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class ValidatorConfigurationContractTest extends TestCase
{
    public function testWithersReplaceOnlyTheirOwnConfiguration(): void
    {
        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2030-01-02T03:04:05.123456+01:00');
            }
        };
        $walker = self::walker();
        $otherWalker = self::walker();
        $required = new Required();
        $rule = new Callback(static function (FieldValue $field, RuleContext $context) use ($required): true|Violations {
            self::assertSame('2030-01-02T03:04:05.123456+01:00', $context->now->format('Y-m-d\TH:i:s.uP'));
            return $required->validate($field, $context);
        });
        $original = new Validator(['initial' => $rule], $walker, $clock, new ValidationLimits(maxRuleEvaluations: 1));

        $this->assertFailure($original, 'initial');
        $changed = $original->withRules(['changed' => $rule]);
        $this->assertFailure($changed, 'changed');
        $walked = $original->withWalker($otherWalker);
        $this->assertFailure($walked, 'initial');
        self::assertSame(2, $walker->calls);
        self::assertSame(1, $otherWalker->calls);
        $this->assertFailure($original, 'initial');

        foreach ([$original, $changed, $walked] as $validator) {
            $two = $validator->withRules(['a' => $rule, 'b' => $rule]);
            try {
                $two->validate(['a' => 1, 'b' => 2]);
                self::fail('A derived validator lost its evaluation budget.');
            } catch (ValidationLimitExceeded $e) {
                self::assertSame('maxRuleEvaluations', $e->limit);
            }
            self::assertTrue($two->withLimits(new ValidationLimits(maxRuleEvaluations: 2))->validate(['a' => 1, 'b' => 2]));
        }
    }

    private function assertFailure(Validator $validator, string $path): void
    {
        $result = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertCount(1, $result);
        self::assertSame($path, $result->items[0]->path->value);
        self::assertSame(Required::REQUIRED_MESSAGE_ID, $result->items[0]->messageId);
    }

    private static function walker(): WalkerInterface
    {
        return new class implements WalkerInterface {
            public int $calls = 0;
            public function walk(array $data, RuleCollectorInterface $rules, TraversalBudgetInterface $budget): iterable
            {
                ++$this->calls;
                yield from (new Walker())->walk($data, $rules, $budget);
            }
        };
    }
}
