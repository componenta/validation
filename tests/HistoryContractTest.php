<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\History;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class HistoryContractTest extends TestCase
{
    public function testIndependentSequencesAndPersistentSnapshots(): void
    {
        $initial = new History(['seed'], ['first', 'first']);
        $next = $initial->withProcessed('second', 'email');
        $changed = $next->withRules(['replacement'])->withFields([]);

        self::assertSame(['seed'], $initial->rules);
        self::assertSame(['first', 'first'], $initial->fields);
        self::assertSame(['seed', 'email'], $next->rules);
        self::assertSame(['first', 'first', 'second'], $next->fields);
        self::assertSame('email', $next->lastRule);
        self::assertSame('second', $next->lastField);
        self::assertSame(['replacement'], $changed->rules);
        self::assertSame([], $changed->fields);
        self::assertNull($changed->lastField);
        self::assertSame('replacement', $changed->lastRule);
    }

    public function testPersistentHistoryAcrossBalancedTreeBoundariesMatchesIndependentLists(): void
    {
        $history = new History(['initial'], ['first', 'first']);
        $rules = ['initial'];
        $fields = ['first', 'first'];
        $saved = [];
        for ($i = 0; $i < 1024; ++$i) {
            $rule = 'r' . ($i % 11);
            $field = 'f' . $i;
            $history = $history->withProcessed($field, $rule);
            $rules[] = $rule;
            $fields[] = $field;
            if ($i < 64 || $i % 31 === 0) {
                $saved[] = [$history, $rules, $fields];
            }
            self::assertSame($rule, $history->lastRule);
            self::assertSame($field, $history->lastField);
        }

        self::assertSame($rules, $history->rules);
        self::assertSame($fields, $history->fields);
        foreach ($saved as [$snapshot, $expectedRules, $expectedFields]) {
            self::assertSame($expectedRules, $snapshot->rules);
            self::assertSame($expectedFields, $snapshot->fields);
            $branch = $snapshot->withRules(['reset'])->withProcessed('branch', 'next');
            self::assertSame(['reset', 'next'], $branch->rules);
            self::assertSame([...$expectedFields, 'branch'], $branch->fields);
            self::assertSame($expectedRules, $snapshot->rules);
        }
    }

    #[RunInSeparateProcess]
    public function testLargeHistoryCanBeReleasedWithoutRecursingThroughEveryEntry(): void
    {
        $history = new History(['seed'], ['first']);
        $saved = null;
        for ($i = 0; $i < 250000; ++$i) {
            $history = $history->withProcessed((string) $i, 'required');
            if ($i === 99999) {
                $saved = $history;
            }
        }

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

    public function testReferencesAndReturnedArraysCannotMutateHistory(): void
    {
        $name = 'original';
        $history = new History([&$name]);
        $name = 'changed';
        $read = $history->rules;
        $read[0] = 'external';
        self::assertSame(['original'], $history->rules);
        $this->expectException(\Error::class);
        $history->rules[] = 'invalid';
    }

    public function testCannotReinitializeAnExistingHistory(): void
    {
        $history = new History(['original']);
        try {
            $history->__construct(['replacement']);
            self::fail('Reinitialization succeeded.');
        } catch (LogicException) {
            self::assertSame(['original'], $history->rules);
        }
    }

    public function testMalformedHistoryIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new History(['not-a-list' => 'rule']);
    }

    public function testNonStringEntriesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new History())->withFields([42]);
    }

    public function testSerializationPreservesOnlyValueSemantics(): void
    {
        $history = (new History())->withProcessed('one', 'required')->withRules(['other', 'other']);
        $copy = unserialize(serialize($history));
        self::assertInstanceOf(History::class, $copy);
        self::assertSame($history->fields, $copy->fields);
        self::assertSame($history->rules, $copy->rules);
        self::assertSame(['other', 'other'], $copy->rules);
        self::assertSame('one', $copy->lastField);
    }

    public function testValidatorRecordsCompletedFailuresAndPreservesContextsAcrossRuns(): void
    {
        $observer = new class implements RuleInterface {
            public string $name { get => 'observe'; }
            public array $contexts = [];
            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                $this->contexts[] = $context;
                return true;
            }
        };
        $validator = new Validator(['first' => new Required(), 'second' => $observer, 'third' => $observer]);
        $result = $validator->validate(['first' => '', 'second' => 2, 'third' => 3]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame(['first'], $observer->contexts[0]->history->fields);
        self::assertSame(['required'], $observer->contexts[0]->history->rules);
        self::assertSame(['first', 'second'], $observer->contexts[1]->history->fields);
        self::assertSame(['required', 'observe'], $observer->contexts[1]->history->rules);
        self::assertTrue($validator->validate(['first' => 'ok', 'third' => 3, 'second' => 2]));
        self::assertSame(['first'], $observer->contexts[2]->history->fields);
        self::assertSame(['first', 'third'], $observer->contexts[3]->history->fields);
        self::assertSame(['first', 'second'], $observer->contexts[1]->history->fields);
    }

    public function testLegacyAttributeProjectionAgreesWithSnapshotAndWithers(): void
    {
        $context = (new Context(['custom' => 42]))->withHistory(new History(['required'], ['email']));
        self::assertSame(['email'], $context->getAttribute(ContextInterface::PROCESSED_FIELDS_ATTRIBUTE));
        self::assertSame('required', $context->attributes[ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE]);
        self::assertTrue($context->hasAttribute(ContextInterface::PROCESSED_FIELDS_ATTRIBUTE));
        $next = $context->withAttribute(ContextInterface::PROCESSED_FIELDS_ATTRIBUTE, ['other']);
        self::assertSame(['other'], $next->history->fields);
        self::assertSame(['email'], $context->history->fields);
        $child = $context->withAttribute('custom', 43);
        self::assertSame($context->history, $child->history);
        self::assertSame(42, $context->getAttribute('custom'));
        self::assertFalse($context->withoutAttribute(ContextInterface::PROCESSED_FIELDS_ATTRIBUTE)->hasAttribute(ContextInterface::PROCESSED_FIELDS_ATTRIBUTE));
    }

    public function testLegacyHistoryAttributesAreAlwaysDerivedFromTheSameSequence(): void
    {
        $context = new Context([
            ContextInterface::PROCESSED_RULES_ATTRIBUTE => ['initial', 'email'],
            ContextInterface::LAST_PROCESSED_FIELD_ATTRIBUTE => 'first',
        ]);
        self::assertSame('email', $context->getAttribute(ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE));
        self::assertSame(['first'], $context->history->fields);
        self::assertSame('first', $context->history->lastField);

        $changed = $context->withProcessedRules(['replacement']);
        self::assertSame('replacement', $changed->history->lastRule);
        self::assertSame('replacement', $changed->attributes[ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE]);
        self::assertSame('email', $context->history->lastRule);
        $next = $changed->withLastProcessedRule('required');
        self::assertSame(['replacement', 'required'], $next->history->rules);
        self::assertSame('required', $next->getAttribute(ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE));

        $removed = $next->withoutAttribute(ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE);
        self::assertFalse($removed->hasAttribute(ContextInterface::PROCESSED_RULES_ATTRIBUTE));
        self::assertFalse($removed->hasAttribute(ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE));
        self::assertSame([], $removed->history->rules);
        self::assertSame(['first'], $removed->history->fields);
        self::assertSame('fallback', $removed->getAttribute(ContextInterface::LAST_PROCESSED_RULE_ATTRIBUTE, 'fallback'));
    }

    public function testExplicitContradictoryHistoryIsRejected(): void
    {
        $context = new Context();
        $this->expectException(InvalidArgumentException::class);
        $context->withAttributes([
            ContextInterface::PROCESSED_FIELDS_ATTRIBUTE => ['first'],
            ContextInterface::LAST_PROCESSED_FIELD_ATTRIBUTE => 'different',
        ]);
    }
}
