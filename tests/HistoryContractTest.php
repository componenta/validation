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
            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Rule\RuleFailure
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
}
