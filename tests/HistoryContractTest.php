<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\History;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class HistoryContractTest extends TestCase
{
    public function testPairedEntriesPreserveOrderDuplicatesAndIndependentSnapshots(): void
    {
        $empty = new History();
        $path = FieldPath::fromSegments(['items', 0, 'a.b']);
        $first = $empty->withProcessed($path, 'required');
        $second = $first->withProcessed($path, 'required');
        $branch = $first->withProcessed(FieldPath::fromString('other'), 'email');
        self::assertCount(0, $empty);
        self::assertSame([], $empty->fields);
        self::assertSame([], $empty->rules);
        self::assertNull($empty->last);
        self::assertNull($empty->lastField);
        self::assertNull($empty->lastRule);
        self::assertCount(1, $first);
        self::assertEquals($path, $first->last->path);
        self::assertSame($path->segments, $first->last->path->segments);
        self::assertSame('required', $first->last->rule);
        self::assertCount(2, $second);
        self::assertSame(['items.0.a\\.b', 'items.0.a\\.b'], $second->fields);
        self::assertSame(['required', 'required'], $second->rules);
        self::assertSame(['items.0.a\\.b', 'other'], $branch->fields);
        self::assertSame(['required', 'email'], $branch->rules);
        self::assertSame('other', $branch->lastField);
        self::assertSame('email', $branch->lastRule);
        self::assertSame(['items.0.a\\.b'], $first->fields);
    }

    public function testPersistentHistoryAcrossBalancedTreeBoundariesMatchesIndependentLists(): void
    {
        $history = new History();
        $rules = [];
        $fields = [];
        $saved = [];
        for ($i = 0; $i < 1024; ++$i) {
            $rule = 'r' . ($i % 11);
            $field = 'f' . ($i % 17);
            $history = $history->withProcessed(FieldPath::fromString($field), $rule);
            $rules[] = $rule;
            $fields[] = $field;
            if ($i < 64 || $i % 31 === 0) {
                $saved[] = [$history, $rules, $fields];
            }
            self::assertCount($i + 1, $history);
            self::assertSame($rule, $history->lastRule);
            self::assertSame($field, $history->lastField);
        }

        self::assertSame($rules, $history->rules);
        self::assertSame($fields, $history->fields);
        foreach ($saved as [$snapshot, $expectedRules, $expectedFields]) {
            self::assertSame($expectedRules, $snapshot->rules);
            self::assertSame($expectedFields, $snapshot->fields);
            $branch = $snapshot->withProcessed(FieldPath::fromString('branch'), 'next');
            self::assertSame([...$expectedRules, 'next'], $branch->rules);
            self::assertSame([...$expectedFields, 'branch'], $branch->fields);
            self::assertSame($expectedRules, $snapshot->rules);
            self::assertSame($expectedFields, $snapshot->fields);
        }
    }

    #[RunInSeparateProcess]
    public function testLargeHistoryCanBeReleasedWithoutRecursingThroughEveryEntry(): void
    {
        $history = (new History())->withProcessed(FieldPath::fromString('first'), 'seed');
        $saved = null;
        for ($i = 0; $i < 250000; ++$i) {
            $history = $history->withProcessed(FieldPath::fromString((string) $i), 'required');
            if ($i === 99999) {
                $saved = $history;
            }
        }

        self::assertCount(250001, $history);
        self::assertCount(250001, $history->fields);
        self::assertSame('249999', $history->lastField);
        self::assertSame('first', $history->fields[0]);
        self::assertSame('99999', $saved->lastField);
        self::assertCount(100001, $saved->rules);
        unset($history);
        self::assertCount(100001, $saved->fields);
        self::assertSame('first', $saved->fields[0]);
        unset($saved);
    }

    public function testHistoryRetainsOnlyCanonicalPathValueNotTheFieldPathObject(): void
    {
        $path = FieldPath::fromSegments(['items', 'a.b', '*']);
        $reference = \WeakReference::create($path);
        $history = (new History())->withProcessed($path, 'required');
        unset($path);
        self::assertNull($reference->get());
        self::assertSame(['items.a\\.b.\\*'], $history->fields);
        self::assertSame(['items', 'a.b', '*'], $history->last->path->segments);
        self::assertSame('required', $history->lastRule);
    }

    public function testReferencesAndReturnedArraysCannotMutateHistory(): void
    {
        $name = 'original';
        $history = (new History())->withProcessed(FieldPath::fromString('field'), $name);
        $name = 'changed';
        $read = $history->rules;
        $read[0] = 'external';
        self::assertSame(['original'], $history->rules);
        $this->expectException(\Error::class);
        $history->rules[] = 'invalid';
    }

    public function testCannotReinitializeAnExistingHistory(): void
    {
        $history = (new History())->withProcessed(FieldPath::fromString('field'), 'original');
        try {
            $history->__construct();
            self::fail('Reinitialization succeeded.');
        } catch (LogicException) {
            self::assertSame(['original'], $history->rules);
        }
        $this->expectException(LogicException::class);
        $history->__unserialize([]);
    }

    #[DataProvider('invalidSerializedEntries')]
    public function testMalformedSerializedHistoryIsRejected(array $data): void
    {
        $history = (new ReflectionClass(History::class))->newInstanceWithoutConstructor();
        $this->expectException(InvalidArgumentException::class);
        $history->__unserialize($data);
    }

    public static function invalidSerializedEntries(): iterable
    {
        yield [['not-a-list' => ['x', 'required']]];
        yield [['rule']];
        yield [[['field']]];
        yield [[['field', 42]]];
        yield [[[42, 'required']]];
        yield [[['field', 'required', 'extra']]];
        yield [[['field' => 'x', 'rule' => 'required']]];
        yield [[['items.*', 'required']]];
        yield [[['valid', 'required'], ['bad']]];
    }

    public function testSerializationPreservesOnlyValueSemantics(): void
    {
        $history = (new History())
            ->withProcessed(FieldPath::fromSegments(['one', '*']), 'required')
            ->withProcessed(FieldPath::fromString('one'), 'email');
        self::assertSame([['one.\\*', 'required'], ['one', 'email']], $history->__serialize());
        $copy = unserialize(serialize($history));
        self::assertInstanceOf(History::class, $copy);
        self::assertSame(['one.\\*', 'one'], $copy->fields);
        self::assertSame(['required', 'email'], $copy->rules);
        self::assertCount(2, $copy);
        self::assertSame('one', $copy->lastField);
        self::assertSame('email', $copy->lastRule);
        $empty = unserialize(serialize(new History()));
        self::assertCount(0, $empty);
        self::assertNull($empty->last);
    }

    public function testValidatorRecordsCompletedFailuresAndPreservesContextsAcrossRuns(): void
    {
        $observer = new class implements RuleInterface {
            public string $name { get => 'observe'; }
            public array $contexts = [];
            public function validate(FieldValue $field, RuleContext $context): true|Violations
            {
                $this->contexts[] = $context;
                return true;
            }
        };
        $validator = new Validator(['first' => new Required(), 'second' => $observer, 'third' => $observer]);
        $result = $validator->validate(['first' => '', 'second' => 2, 'third' => 3]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['first'], $observer->contexts[0]->history->fields);
        self::assertSame(['required'], $observer->contexts[0]->history->rules);
        self::assertSame(['first', 'second'], $observer->contexts[1]->history->fields);
        self::assertSame(['required', 'observe'], $observer->contexts[1]->history->rules);
        self::assertTrue($validator->validate(['first' => 'ok', 'third' => 3, 'second' => 2]));
        self::assertSame(['first'], $observer->contexts[2]->history->fields);
        self::assertSame(['first', 'third'], $observer->contexts[3]->history->fields);
        self::assertSame(['first', 'second'], $observer->contexts[1]->history->fields);
    }

    public function testCompositeChildrenObserveSameHistoryAndOnlyTopLevelCompletionIsRecorded(): void
    {
        $observed = [];
        $child = new Callback(static function (FieldValue $field, RuleContext $context) use (&$observed): true {
            $observed[] = $context->history;
            return true;
        });
        $composite = new AllOf($child, $child);
        $validator = new Validator(['first' => $composite, 'second' => $child]);
        self::assertTrue($validator->validate(['first' => 1, 'second' => 2]));
        self::assertCount(3, $observed);
        self::assertSame($observed[0], $observed[1]);
        self::assertCount(0, $observed[0]);
        self::assertSame(['first'], $observed[2]->fields);
        self::assertSame([$composite->name], $observed[2]->rules);
    }
}
