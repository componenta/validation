<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

final class RuleContextContractTest extends TestCase
{
    public function testContextsShareOneReferenceTimeAndKeepIndependentHistory(): void
    {
        $clock = new class implements ClockInterface {
            public int $calls = 0;
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2030-01-01T00:00:0' . ++$this->calls . '+00:00');
            }
        };
        $observer = new class implements RuleInterface {
            public string $name { get => 'observe'; }
            public array $contexts = [];
            public array $fields = [];
            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                if (!$context instanceof RuleContext) {
                    throw new \LogicException('Expected runtime context.');
                }
                $this->contexts[] = $context;
                $this->fields[] = $field;
                $time = $context->now;
                $time->__construct('2040-01-01T00:00:00Z');
                return true;
            }
        };
        $validator = new Validator(['first' => $observer, 'second' => $observer], clock: $clock);
        self::assertTrue($validator->validate(['first' => null], new ValidationOptions(stopOnFirstFailure: true)));
        [$first, $second] = $observer->contexts;
        self::assertSame(1, $clock->calls);
        self::assertTrue($observer->fields[0]->present);
        self::assertFalse($observer->fields[1]->present);
        self::assertSame(['first' => null], $second->data);
        self::assertTrue($second->resolve('first')->present);
        self::assertNull($second->resolve('first')->value);
        self::assertSame([], $first->history->fields);
        self::assertSame(['first'], $second->history->fields);
        self::assertSame(['observe'], $second->history->rules);
        self::assertTrue($second->stopOnFirstFailure);
        self::assertSame($first->budget, $second->budget);
        self::assertSame('2030-01-01T00:00:01+00:00', $first->now->format(DATE_ATOM));
        self::assertSame($first->now->format(DATE_ATOM), $second->now->format(DATE_ATOM));
        self::assertTrue($validator->validate(['first' => 1, 'second' => 2]));
        self::assertSame(2, $clock->calls);
        self::assertSame([], $observer->contexts[2]->history->fields);
    }

    public function testInputObjectsAreBorrowedButArraySlotsCannotBeChanged(): void
    {
        $object = new \stdClass();
        $rule = new class($object) implements RuleInterface {
            public string $name { get => 'observe'; }
            public ?RuleContext $observed = null;
            public function __construct(private object $expected) {}
            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                if (!$context instanceof RuleContext || $context->data['object'] !== $this->expected) {
                    throw new \LogicException('Borrowed identity was not retained.');
                }
                $this->observed = $context;
                return true;
            }
        };
        $value = 'original';
        self::assertTrue((new Validator(['name' => $rule]))->validate(['name' => &$value, 'object' => $object]));
        $value = 'changed';
        self::assertSame('original', $rule->observed->data['name']);
        self::assertSame($object, $rule->observed->data['object']);
        $this->expectException(\Error::class);
        $rule->observed->data['name'] = 'invalid';
    }

    public function testResolvedSubarraysRemainIndependentOfCallerReferences(): void
    {
        $value = 'original';
        $data = ['items' => [['value' => &$value]]];
        $context = new RuleContext($data);
        $direct = \Componenta\Validation\Internal\FieldResolver::resolve($data, 'items');
        $first = $context->resolve('items');
        $value = 'changed';
        $second = $context->resolve('items');
        self::assertTrue($first->present);
        self::assertSame([['value' => 'original']], $direct->value);
        self::assertSame([['value' => 'original']], $first->value);
        self::assertSame($first->value, $second->value);
        $local = $first->value;
        $local[0]['value'] = 'local';
        self::assertSame([['value' => 'original']], $context->resolve('items')->value);
    }

    public function testReferenceTimeIsCapturedBeforeMaterializingInput(): void
    {
        foreach ([
            new \DateTime('2030-01-01T00:00:00.123456+01:00'),
            new DateTimeImmutable('2030-01-01T00:00:00.123456+01:00'),
        ] as $reference) {
            $input = (static function () use ($reference): iterable {
                // Even DateTimeImmutable can be reinitialized through its constructor.
                $reference->__construct('2040-01-01T00:00:00Z');
                yield 'value' => 'prepared';
            })();

            $context = new RuleContext($input, now: $reference);
            self::assertSame(['value' => 'prepared'], $context->data);
            self::assertSame('2040-01-01T00:00:00+00:00', $reference->format(DATE_ATOM));
            self::assertSame('2030-01-01T00:00:00.123456+01:00', $context->now->format('Y-m-d\TH:i:s.uP'));
        }
    }

    public function testDateRuleUsesClockObservationMadeBeforeGeneratorSideEffects(): void
    {
        $clock = new class implements ClockInterface {
            public DateTimeImmutable $value;
            public int $calls = 0;

            public function __construct()
            {
                $this->value = new DateTimeImmutable('2030-01-01T00:00:00Z');
            }

            public function now(): DateTimeImmutable
            {
                ++$this->calls;
                return $this->value;
            }
        };
        $input = (static function () use ($clock): iterable {
            $clock->value->__construct('2020-01-01T00:00:00Z');
            yield 'date' => '2025-01-01T00:00:00Z';
        })();

        $validator = new Validator(['date' => new \Componenta\Validation\Rule\Before('now')], clock: $clock);
        self::assertTrue($validator->validate($input));
        self::assertSame(1, $clock->calls);

        // A later run still receives a fresh observation from the clock.
        $result = $validator->validate(['date' => '2025-01-01T00:00:00Z']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame('validation.before.not_before', $result->items[0]->messageId);
        self::assertSame(2, $clock->calls);
    }
}
