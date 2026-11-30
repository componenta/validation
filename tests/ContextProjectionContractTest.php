<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\ContextInterface as Keys;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\History;
use Componenta\Validation\Rule\Required;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContextProjectionContractTest extends TestCase
{
    public function testExplicitNullIsNotAnAbsentAttribute(): void
    {
        $context = new Context(['value' => null, 'zero' => 0, 'false' => false]);
        $fallback = new \stdClass();
        foreach (['value' => null, 'zero' => 0, 'false' => false] as $name => $expected) {
            self::assertTrue($context->hasAttribute($name));
            self::assertSame($expected, $context->getAttribute($name, $fallback));
        }
        self::assertFalse($context->hasAttribute('absent'));
        self::assertSame($fallback, $context->getAttribute('absent', $fallback));

        $removed = $context->withoutAttribute('value');
        self::assertFalse($removed->hasAttribute('value'));
        self::assertSame($fallback, $removed->getAttribute('value', $fallback));
        self::assertTrue($context->hasAttribute('value'));
        self::assertNull($context->getAttribute('value', $fallback));
    }

    public function testHistoryProjectionIsAbsentUntilSuppliedAndNullWhenExplicitlyEmpty(): void
    {
        $original = new Context(['marker' => 'original']);
        $empty = $original->withHistory(new History());
        self::assertNotSame($original, $empty);
        self::assertSame(['marker' => 'original'], $original->attributes);
        foreach ([
            Keys::PROCESSED_RULES_ATTRIBUTE => [],
            Keys::LAST_PROCESSED_RULE_ATTRIBUTE => null,
            Keys::PROCESSED_FIELDS_ATTRIBUTE => [],
            Keys::LAST_PROCESSED_FIELD_ATTRIBUTE => null,
        ] as $key => $expected) {
            self::assertFalse($original->hasAttribute($key));
            self::assertSame('absent', $original->getAttribute($key, 'absent'));
            self::assertTrue($empty->hasAttribute($key));
            self::assertArrayHasKey($key, $empty->attributes);
            self::assertSame($expected, $empty->attributes[$key]);
            self::assertSame($expected, $empty->getAttribute($key, 'absent'));
        }
        self::assertSame(['marker' => 'original'], $original->attributes);
        self::assertSame('original', $empty->getAttribute('marker'));
    }

    #[DataProvider('historyKeys')]
    public function testRemovingEitherProjectedKeyRemovesOnlyItsSequence(string $removed, bool $rules): void
    {
        $seed = new History(['required', 'email'], ['first', 'last']);
        $context = (new Context(['marker' => 42]))->withHistory($seed);
        $next = $context->withoutAttribute($removed);
        self::assertNotSame($context, $next);

        $absent = $rules
            ? [Keys::PROCESSED_RULES_ATTRIBUTE, Keys::LAST_PROCESSED_RULE_ATTRIBUTE]
            : [Keys::PROCESSED_FIELDS_ATTRIBUTE, Keys::LAST_PROCESSED_FIELD_ATTRIBUTE];
        foreach ($absent as $key) {
            self::assertFalse($next->hasAttribute($key));
            self::assertArrayNotHasKey($key, $next->attributes);
            self::assertSame('missing', $next->getAttribute($key, 'missing'));
            self::assertTrue($context->hasAttribute($key));
        }
        self::assertSame($rules ? [] : ['required', 'email'], $next->history->rules);
        self::assertSame($rules ? ['first', 'last'] : [], $next->history->fields);
        self::assertSame(42, $next->getAttribute('marker'));
        self::assertSame($seed, $context->history);
        self::assertSame(['required', 'email'], $seed->rules);
        self::assertSame(['first', 'last'], $seed->fields);
    }

    public static function historyKeys(): iterable
    {
        yield [Keys::PROCESSED_RULES_ATTRIBUTE, true];
        yield [Keys::LAST_PROCESSED_RULE_ATTRIBUTE, true];
        yield [Keys::PROCESSED_FIELDS_ATTRIBUTE, false];
        yield [Keys::LAST_PROCESSED_FIELD_ATTRIBUTE, false];
    }

    public function testHistoryWithersPreserveOrderDuplicatesAndOtherAttributes(): void
    {
        $initial = new Context(['marker' => 42]);
        $seed = $initial->withProcessedRules(['r', 'r'])->withProcessedFields(['a', 'b']);
        $same = $seed->withLastProcessedRule('r')->withLastProcessedField('b');
        self::assertSame(['r', 'r'], $same->history->rules);
        self::assertSame(['a', 'b'], $same->history->fields);
        $next = $same->withLastProcessedRule('s')->withLastProcessedField('c');
        self::assertSame(['r', 'r', 's'], $next->getAttribute(Keys::PROCESSED_RULES_ATTRIBUTE));
        self::assertSame(['a', 'b', 'c'], $next->getAttribute(Keys::PROCESSED_FIELDS_ATTRIBUTE));
        self::assertSame('s', $next->getAttribute(Keys::LAST_PROCESSED_RULE_ATTRIBUTE));
        self::assertSame('c', $next->getAttribute(Keys::LAST_PROCESSED_FIELD_ATTRIBUTE));
        self::assertSame(42, $next->getAttribute('marker'));
        self::assertSame(['r', 'r'], $seed->history->rules);
        self::assertSame(['a', 'b'], $seed->history->fields);
        self::assertSame([], $initial->history->rules);
        self::assertSame([], $initial->history->fields);
    }

    #[DataProvider('invalidHistoryUpdates')]
    public function testInvalidHistoryUpdatesAreAtomic(array $updates): void
    {
        $context = (new Context(['marker' => 1]))->withHistory(new History(['r'], ['f']));
        try {
            $context->withAttributes($updates + ['marker' => 2]);
            self::fail('Invalid history was accepted.');
        } catch (InvalidArgumentException) {
            self::assertSame(['r'], $context->history->rules);
            self::assertSame(['f'], $context->history->fields);
            self::assertSame(1, $context->getAttribute('marker'));
        }
    }

    public static function invalidHistoryUpdates(): iterable
    {
        yield 'not iterable' => [[Keys::PROCESSED_RULES_ATTRIBUTE => 'r']];
        yield 'null sequence' => [[Keys::PROCESSED_FIELDS_ATTRIBUTE => null]];
        yield 'non-string member' => [[Keys::PROCESSED_RULES_ATTRIBUTE => ['r', false]]];
        yield 'invalid last' => [[Keys::LAST_PROCESSED_FIELD_ATTRIBUTE => 1]];
        yield 'null last of nonempty sequence' => [[Keys::LAST_PROCESSED_RULE_ATTRIBUTE => null]];
        yield 'contradictory sequence and last' => [[Keys::PROCESSED_RULES_ATTRIBUTE => ['r'], Keys::LAST_PROCESSED_RULE_ATTRIBUTE => 'other']];
        yield 'numeric attribute key' => [[1 => 'invalid']];
    }

    public function testLegacyIterableHistoryIsConsumedOnceAndSnapshotted(): void
    {
        $calls = 0;
        $sequence = (static function () use (&$calls): iterable {
            ++$calls;
            yield 'first' => 'r';
            yield 'second' => 'r';
        })();
        $context = new Context([
            Keys::PROCESSED_RULES_ATTRIBUTE => $sequence,
            Keys::LAST_PROCESSED_RULE_ATTRIBUTE => 'r',
        ]);
        self::assertSame(['r', 'r'], $context->history->rules);
        self::assertSame(['r', 'r'], $context->getAttribute(Keys::PROCESSED_RULES_ATTRIBUTE));
        self::assertSame('r', $context->history->lastRule);
        self::assertSame(1, $calls);
    }

    #[DataProvider('optionFactories')]
    public function testOptionFactoriesAndWithersHaveEquivalentKeys(string $factory, string $wither, string $key, mixed $value): void
    {
        $options = Context::$factory($value);
        self::assertSame([$key => $value], $options->attributes);
        $initial = new Context(['marker' => 42]);
        $next = $initial->$wither($value);
        self::assertSame(['marker' => 42, $key => $value], $next->attributes);
        self::assertSame(['marker' => 42], $initial->attributes);
    }

    public static function optionFactories(): iterable
    {
        yield ['locale', 'withLocale', Keys::LOCALE_ATTRIBUTE, 'ru_RU'];
        yield ['validationData', 'withValidationData', Keys::VALIDATION_DATA_ATTRIBUTE, ['x' => 7]];
        yield ['throwOnFailure', 'withThrowOnFailure', Keys::THROW_ON_FAILURE_ATTRIBUTE, false];
        yield ['stopOnFirstFailure', 'withStopOnFirstFailure', Keys::STOP_ON_FIRST_FAILURE_ATTRIBUTE, false];
        yield ['currentPath', 'withCurrentPath', Keys::CURRENT_PATH_ATTRIBUTE, 'a.b'];
        yield ['currentField', 'withCurrentField', Keys::CURRENT_FIELD_ATTRIBUTE, 'b'];
        yield ['currentRule', 'withCurrentRule', Keys::CURRENT_RULE_ATTRIBUTE, 'required'];
        yield ['validationRules', 'withValidationRules', Keys::VALIDATION_RULES_ATTRIBUTE, ['x' => new Required()]];
        yield ['skipMissingRules', 'withSkipMissingRules', Keys::SKIP_MISSING_RULES_ATTRIBUTE, false];
        yield ['messageFormatter', 'withMessageFormatter', Keys::MESSAGE_FORMATTER_ATTRIBUTE, new MessageFormatter(new Dictionary([]))];
    }

    public function testDefaultBooleanOptionsAreEnabled(): void
    {
        self::assertTrue(Context::throwOnFailure()->getAttribute(Keys::THROW_ON_FAILURE_ATTRIBUTE));
        self::assertTrue(new ValidationOptions(stopOnFirstFailure: true)->getAttribute(Keys::STOP_ON_FIRST_FAILURE_ATTRIBUTE));
        self::assertTrue(Context::skipMissingRules()->getAttribute(Keys::SKIP_MISSING_RULES_ATTRIBUTE));
        $context = (new Context())->withThrowOnFailure()->withStopOnFirstFailure()->withSkipMissingRules();
        self::assertSame([
            Keys::THROW_ON_FAILURE_ATTRIBUTE => true,
            Keys::STOP_ON_FIRST_FAILURE_ATTRIBUTE => true,
            Keys::SKIP_MISSING_RULES_ATTRIBUTE => true,
        ], $context->attributes);
    }

    public function testExistingContextCannotBeReinitialized(): void
    {
        $context = new Context(['value' => 42]);
        try {
            $context->__construct(['value' => 0]);
            self::fail('Reinitialized context.');
        } catch (LogicException $failure) {
            self::assertSame('Context is already initialized.', $failure->getMessage());
            self::assertSame(42, $context->getAttribute('value'));
        }
    }
}
