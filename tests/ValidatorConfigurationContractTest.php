<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Exception\ValidationLimitExceeded;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use Componenta\Validation\ValidationLimits;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Walker;
use Componenta\Validation\Walker\WalkerInterface;
use Componenta\Validation\Walker\TraversalBudgetInterface;
use DateTimeImmutable;
use InvalidArgumentException;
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
        $formatter = new MessageFormatter(new Dictionary([
            'first' => [Required::REQUIRED_MESSAGE_ID => 'first :attribute'],
            'second' => [Required::REQUIRED_MESSAGE_ID => 'second :attribute'],
        ]));
        $otherFormatter = new MessageFormatter(new Dictionary([
            'first' => [Required::REQUIRED_MESSAGE_ID => 'changed :attribute'],
        ]));
        $required = new Required();
        $rule = new Callback(static function (FieldValue $field, RuleContext $context) use ($required): true|RuleFailure {
            self::assertSame('2030-01-02T03:04:05.123456+01:00', $context->now->format('Y-m-d\TH:i:s.uP'));
            return $required->validate($field, $context);
        });
        $original = new Validator(['initial' => $rule], $walker, $formatter, 'first', $clock, new ValidationLimits(maxRuleEvaluations: 1));

        $this->assertMessages($original, ['initial' => 'first initial']);
        $changed = $original->withRules(['changed' => $rule]);
        $this->assertMessages($changed, ['changed' => 'first changed']);
        $localized = $changed->withLocale('second');
        $this->assertMessages($localized, ['changed' => 'second changed']);
        $formatted = $original->withFormatter($otherFormatter);
        $this->assertMessages($formatted, ['initial' => 'changed initial']);
        $walked = $original->withWalker($otherWalker);
        $this->assertMessages($walked, ['initial' => 'first initial']);
        self::assertSame(4, $walker->calls);
        self::assertSame(1, $otherWalker->calls);
        $this->assertMessages($original, ['initial' => 'first initial']);

        foreach ([$original, $changed, $localized, $formatted, $walked] as $validator) {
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

    public function testEmptyLocaleIsRejectedAtConstructionAndWither(): void
    {
        $validator = new Validator(['x' => new Required()]);
        try {
            new Validator(['x' => new Required()], locale: '');
            self::fail('An empty locale was accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertSame('Validation locale must not be empty.', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $validator->withLocale('');
    }

    private function assertMessages(Validator $validator, array $expected): void
    {
        $result = $validator->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame($expected, $result->toArray());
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
