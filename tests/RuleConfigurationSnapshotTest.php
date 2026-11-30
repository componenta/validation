<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Conditions;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\In;
use Componenta\Validation\Rule\NotIn;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RuleConfigurationSnapshotTest extends TestCase
{
    public function testMembershipListsOwnArraySlotsAndRetainObjectIdentity(): void
    {
        $entry = 'original';
        $object = new \stdClass();
        $values = ['literal', ['nested' => &$entry], $object];
        $in = new In($values);
        $notIn = new NotIn($values);
        $entry = 'changed';

        foreach (['literal', ['nested' => 'original'], $object] as $value) {
            self::assertTrue($in($value));
            self::assertFalse($notIn($value));
        }
        foreach ([['nested' => 'changed'], clone $object] as $value) {
            self::assertFalse($in($value));
            self::assertTrue($notIn($value));
        }
    }

    public function testConditionalRulesCannotBeChangedThroughReferencesInExpectedValues(): void
    {
        $state = 'original';
        $expected = ['state' => &$state];
        $path = FieldPath::fromString('field');
        $missing = FieldValue::missing($path);
        $filled = FieldValue::present($path, 'present');
        $cases = [
            [new When(Conditions::equals('other', $expected), new Required()), $missing, false],
            [new When(Conditions::equals('other', $expected), new Prohibited()), $filled, false],
            [new When(Conditions::not(Conditions::equals('other', $expected)), new Required()), $missing, true],
            [new When(Conditions::not(Conditions::equals('other', $expected)), new Prohibited()), $filled, true],
            [When::forField('other', $expected, new Prohibited(), new Required()), $missing, true],
            [When::forField('other', $expected, new Required()), $missing, false],
        ];
        $state = 'changed';
        $matching = new RuleContext(['other' => ['state' => 'original']]);
        $nonmatching = new RuleContext(['other' => ['state' => 'changed']]);
        foreach ($cases as [$rule, $field, $success]) {
            $result = $rule->validate($field, $matching);
            $otherResult = $rule->validate($field, $nonmatching);
            if ($success) {
                self::assertTrue($result, $rule->name);
                self::assertInstanceOf(Violations::class, $otherResult, $rule->name);
            } else {
                self::assertInstanceOf(Violations::class, $result, $rule->name);
                self::assertTrue($otherResult, $rule->name);
            }
        }
    }

    public function testRecursiveConfigurationIsRejectedBeforeComparison(): void
    {
        $array = [];
        $array['self'] = &$array;
        $this->expectException(InvalidArgumentException::class);
        new In([$array]);
    }

    public function testMembershipDiagnosticsDescribeConfiguredValuesWithoutCastingObjectsOrExposingRejectedInput(): void
    {
        $resource = fopen('php://memory', 'r+');
        self::assertIsResource($resource);
        $object = new class implements \Stringable {
            public function __toString(): string
            {
                throw new \LogicException('Membership diagnostics must not execute object conversion.');
            }
        };
        try {
            $candidates = ['first' => true, false, null, 1, 1.25, '', 'text', [], $object, $resource];
            $path = FieldPath::fromSegments(['items', 'a.b']);
            $context = new RuleContext();
            $in = new In($candidates);
            $notIn = new NotIn($candidates);
            $description = 'true, false, null, 1, 1.25, , text, array, object, resource';

            foreach ([
                [$in, FieldValue::present($path, 'private-rejected-value'), 'validation.in'],
                [$notIn, FieldValue::present($path, true), 'validation.not_in'],
                [$in, FieldValue::missing($path), 'validation.in'],
                [$notIn, FieldValue::missing($path), 'validation.not_in'],
            ] as [$rule, $field, $id]) {
                $result = $rule->validate($field, $context);
                self::assertInstanceOf(Violations::class, $result);
                self::assertSame([
                    ['items.a\\.b', ['items', 'a.b'], $id, ['values' => $description]],
                ], RuleHarness::metadata($result));
            }
            self::assertTrue($in(null));
            self::assertTrue($in->validate(FieldValue::present($path, null), $context));
            self::assertFalse($notIn(null));

            fclose($resource);
            // Borrowed resources retain their native lifecycle; diagnostic
            // type labels must not pretend that a closed resource is open.
            $result = $in->validate(FieldValue::present($path, 'different'), $context);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([
                ['items.a\\.b', ['items', 'a.b'], 'validation.in',
                    ['values' => 'true, false, null, 1, 1.25, , text, array, object, resource (closed)']],
            ], RuleHarness::metadata($result));
        } finally {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
    }

    public function testMembershipDiagnosticsRetainEveryValueAcrossRepeatedFailures(): void
    {
        $values = array_map(static fn (int $i): string => 'candidate-' . $i, range(1, 500));
        $label = implode(', ', $values);
        $context = new \Componenta\Validation\RuleContext();
        foreach ([new In($values), new NotIn($values)] as $rule) {
            $input = $rule instanceof In ? 'missing' : $values[0];
            for ($i = 0; $i < 20; ++$i) {
                $path = \Componenta\Validation\Field\FieldPath::fromSegments(['rows', $i]);
                $result = $rule->validate(\Componenta\Validation\Field\FieldValue::present($path, $input), $context);
                self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, $result);
                self::assertCount(1, $result);
                self::assertSame($path, $result->items[0]->path);
                self::assertSame(['values' => $label], $result->items[0]->parameters);
            }
        }
    }

    public function testMembershipDiagnosticFloatRenderingFollowsCurrentPrecision(): void
    {
        $original = ini_get('precision');
        $context = new \Componenta\Validation\RuleContext();
        $path = \Componenta\Validation\Field\FieldPath::fromString('value');
        $in = new In([1.23456789]);
        $notIn = new NotIn([1.23456789]);
        try {
            foreach ([4, 8, 4] as $precision) {
                ini_set('precision', (string) $precision);
                foreach ([[$in, 'other'], [$notIn, 1.23456789]] as [$rule, $input]) {
                    $result = $rule->validate(\Componenta\Validation\Field\FieldValue::present($path, $input), $context);
                    self::assertInstanceOf(\Componenta\Validation\Error\Violations::class, $result);
                    self::assertSame(['values' => (string) 1.23456789], $result->items[0]->parameters);
                }
            }
        } finally {
            ini_set('precision', (string) $original);
        }
    }

    public function testMembershipRuleRoundTripRebuildsDiagnosticsFromRestoredConfiguration(): void
    {
        $resource = fopen('php://memory', 'r+');
        self::assertIsResource($resource);
        fclose($resource);
        // Native PHP serialization restores resources as integer zero.
        // Derived labels must describe the restored configuration, not the
        // live resource state captured before serialization.
        $values = ['text' => 'allowed', 'closed' => $resource, 'float' => 1.25];
        $restored = unserialize(serialize($values));
        self::assertSame(['text' => 'allowed', 'closed' => 0, 'float' => 1.25], $restored);
        $field = FieldValue::missing(FieldPath::fromString('value'));
        $context = new RuleContext();

        foreach ([In::class, NotIn::class] as $class) {
            foreach ([true, false] as $strict) {
                $rule = new $class($values, $strict);
                $cold = serialize($rule);
                $failure = $rule->validate($field, $context);
                self::assertInstanceOf(Violations::class, $failure);
                self::assertSame(['values' => 'allowed, resource (closed), 1.25'], $failure->items[0]->parameters);
                $warm = serialize($rule);
                self::assertSame($cold, $warm, 'Derived state must not change serialized configuration.');

                foreach ([$cold, $warm] as $encoded) {
                    $copy = unserialize($encoded);
                    self::assertInstanceOf($class, $copy);
                    $result = $copy->validate($field, $context);
                    self::assertInstanceOf(Violations::class, $result);
                    self::assertSame($failure->items[0]->messageId, $result->items[0]->messageId);
                    self::assertSame(['values' => 'allowed, 0, 1.25'], $result->items[0]->parameters);
                    foreach ([0, '0', 1.25, '1.25', 'allowed', 'missing', null] as $value) {
                        $matches = in_array($value, $restored, $strict);
                        self::assertSame($class === In::class ? $matches : !$matches, $copy($value));
                    }
                }
            }
        }
    }

    public function testMembershipRuleSerializationRetainsSharedObjectIdentity(): void
    {
        $object = new \stdClass();
        $context = new RuleContext();
        $field = FieldValue::missing(FieldPath::fromString('value'));
        foreach ([In::class, NotIn::class] as $class) {
            $rule = new $class([$object]);
            $before = $rule->validate($field, $context);
            self::assertInstanceOf(Violations::class, $before);
            [$copy, $candidate] = unserialize(serialize([$rule, $object]));
            self::assertSame($class === In::class, $copy($candidate));
            self::assertSame($class !== In::class, $copy(clone $candidate));
            $after = $copy->validate($field, $context);
            self::assertInstanceOf(Violations::class, $after);
            self::assertSame($before->items[0]->parameters, $after->items[0]->parameters);
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedSerializedMembershipRules')]
    public function testMalformedSerializedMembershipConfigurationIsRejected(string $class, array $data): void
    {
        $rule = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid serialized membership rule.');
        $rule->__unserialize($data);
    }

    public static function malformedSerializedMembershipRules(): iterable
    {
        foreach ([In::class, NotIn::class] as $class) {
            foreach ([[], [[]], [[], true, null], [[], 'true'], ['allowed', true], ['values' => [], 'strict' => true]] as $data) {
                yield [$class, $data];
            }
        }
    }

    public function testMembershipDiagnosticsRenderNonfiniteFloatsWithoutWarnings(): void
    {
        $path = FieldPath::fromString('value');
        $field = FieldValue::missing($path);
        $context = new RuleContext();
        $values = [NAN, INF, -INF, -0.0, 0.0, true, false, null, 1.25, 'NAN'];
        $rules = [new In($values), new NotIn($values)];
        $labels = [];
        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            foreach ($rules as $rule) {
                for ($i = 0; $i < 2; ++$i) {
                    $result = $rule->validate($field, $context);
                    if (!$result instanceof Violations) {
                        throw new \LogicException('Missing membership field was accepted.');
                    }
                    $labels[] = $result->items[0]->parameters['values'];
                }
            }
        } finally {
            restore_error_handler();
        }
        self::assertSame(array_fill(0, 4, 'NAN, INF, -INF, -0, 0, true, false, null, 1.25, NAN'), $labels);
    }

    public function testMembershipDiagnosticCacheTracksPrecisionAndEachBorrowedResourceIndependently(): void
    {
        $resources = [fopen('php://memory', 'r+'), fopen('php://memory', 'r+')];
        foreach ($resources as $resource) {
            self::assertIsResource($resource);
        }
        $originalPrecision = ini_get('precision');
        $originalSerializePrecision = ini_get('serialize_precision');
        $field = FieldValue::missing(FieldPath::fromString('value'));
        $context = new RuleContext();
        $value = 1.234567890123456;
        $values = [$value, $resources[0], NAN, $resources[1], INF, -INF, -0.0];
        $rules = [new In($values), new NotIn($values)];
        $retained = [];
        try {
            foreach ([4, 17, -1, 4] as $step => $precision) {
                ini_set('precision', (string) $precision);
                // Serialization precision is not the string-casting precision.
                ini_set('serialize_precision', (string) (17 - $step));
                if ($step === 1) {
                    fclose($resources[0]);
                }
                if ($step === 2) {
                    fclose($resources[1]);
                }
                $expected = implode(', ', [
                    (string) $value,
                    gettype($resources[0]),
                    'NAN',
                    gettype($resources[1]),
                    'INF',
                    '-INF',
                    '-0',
                ]);
                foreach ($rules as $rule) {
                    for ($i = 0; $i < 3; ++$i) {
                        $result = $rule->validate($field, $context);
                        self::assertInstanceOf(Violations::class, $result);
                        self::assertSame(['values' => $expected], $result->items[0]->parameters);
                        $retained[] = [$result->items[0], $expected];
                    }
                }
            }

            // Refreshing a rule's cache cannot modify a previous detached violation.
            foreach ($retained as [$violation, $expected]) {
                self::assertSame(['values' => $expected], $violation->parameters);
            }
        } finally {
            foreach ($resources as $resource) {
                if (is_resource($resource)) {
                    fclose($resource);
                }
            }
            ini_set('precision', (string) $originalPrecision);
            ini_set('serialize_precision', (string) $originalSerializePrecision);
        }
    }
}
