<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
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
        self::assertTrue($validator->validate(['first' => null], Context::stopOnFirstFailure()));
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
        self::assertSame('observe', $second->ruleName);
        self::assertSame(['first', 'second'], array_keys($second->rules));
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
}
