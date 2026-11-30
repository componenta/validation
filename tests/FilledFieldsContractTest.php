<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\FilledFields;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FilledFieldsContractTest extends TestCase
{
    public function testInclusiveBoundsMatchAnIndependentCountOracle(): void
    {
        $factory = new RuleFactory();
        foreach ([[0, 0], [1, null], [null, 1], [1, 1], [2, 3], [2, 2], [null, 0], [0, null], [3, null]] as [$min, $max]) {
            $rules = [
                new FilledFields(['a', 'b'], $min, $max),
                $factory->createNamed('filled_fields', [$min, $max, 'a', 'b']),
                $factory->createRule('filled_fields(' . json_encode($min, JSON_THROW_ON_ERROR) . ',' . json_encode($max, JSON_THROW_ON_ERROR) . ',"a","b")'),
            ];
            foreach (range(0, 7) as $mask) {
                $data = [];
                if ($mask & 1) { $data['value'] = false; }
                if ($mask & 2) { $data['a'] = 0; }
                if ($mask & 4) { $data['b'] = '0'; }
                $count = (int) (($mask & 1) !== 0) + (int) (($mask & 2) !== 0) + (int) (($mask & 4) !== 0);
                $expected = ($min === null || $count >= $min) && ($max === null || $count <= $max);
                foreach ($rules as $rule) {
                    self::assertSame($expected, (new Validator(['value' => $rule]))->validate($data) === true);
                }
            }
        }
    }

    public function testConvenienceDeclarationsUseCanonicalCardinalityDiagnostics(): void
    {
        $factory = new RuleFactory();
        foreach ([
            ['exactly_one', ['a' => 1, 'b' => 1], 'range', ['min' => 1, 'max' => 1, 'actual' => 2]],
            ['at_least_one', [], 'min', ['min' => 1, 'actual' => 0]],
            ['mutually_exclusive', ['a' => false, 'b' => 0], 'max', ['max' => 1, 'actual' => 2]],
        ] as [$name, $data, $kind, $parameters]) {
            foreach ([$factory->createRule($name . '("a","b")'), $factory->createNamed($name, ['a', 'b'])] as $rule) {
                self::assertInstanceOf(FilledFields::class, $rule);
                self::assertSame('filled_fields', $rule->name);
                $field = FieldValue::missing(FieldPath::fromString('value'));
                $result = $rule->validate($field, new RuleContext($data));
                self::assertInstanceOf(Violations::class, $result);
                self::assertCount(1, $result);
                self::assertSame('validation.filled_fields.' . $kind, $result->items[0]->messageId);
                self::assertSame(['fields' => 'value, a, b', ...$parameters], $result->items[0]->parameters);
            }
        }
    }

    public function testGeneralDiagnosticsAreLocalizedAndPreserveActualCount(): void
    {
        $factory = new RuleFactory();
        $field = FieldValue::missing(FieldPath::fromString('value'));
        foreach ([
            ['filled_fields(2,null,"a","b")', [], 'min', ['min' => 2, 'actual' => 0]],
            ['filled_fields(null,0,"a","b")', ['a' => 1], 'max', ['max' => 0, 'actual' => 1]],
            ['filled_fields(2,3,"a","b")', [], 'range', ['min' => 2, 'max' => 3, 'actual' => 0]],
        ] as [$definition, $data, $kind, $parameters]) {
            $result = $factory->createRule($definition)->validate($field, new RuleContext($data));
            self::assertInstanceOf(Violations::class, $result);
            $violation = $result->items[0];
            self::assertSame('validation.filled_fields.' . $kind, $violation->messageId);
            self::assertSame(['fields' => 'value, a, b', ...$parameters], $violation->parameters);
            foreach (Dictionary::loadAll()->messages as $locale => $messages) {
                self::assertArrayHasKey($violation->messageId, $messages);
                $text = (new MessageFormatter(new Dictionary([$locale => $messages])))->format($violation, $locale);
                self::assertNotSame('', $text);
                self::assertDoesNotMatchRegularExpression('/:(fields|min|max|actual)\b/', $text);
            }
        }
    }

    #[DataProvider('badBounds')]
    public function testInvalidBoundsFailAtConstruction(?int $min, ?int $max): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FilledFields(['a'], $min, $max);
    }

    public static function badBounds(): iterable
    {
        yield [null, null];
        yield [-1, null];
        yield [null, -1];
        yield [3, 2];
    }

    public function testWildcardReferencesRemainLocalAndConflictsCannotBeSkipped(): void
    {
        $validator = new Validator(['items.*.value' => new FilledFields(['items.*.a', 'items.*.b'], min: 2)]);
        $result = $validator->validate(['items' => [['a' => false, 'b' => 0], ['a' => 1, 'b' => null]]]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['items.1.value'], array_keys($result->groupByPath()));

        $rule = new FilledFields(['items.*.a', 'items.0.a'], min: 0);
        $this->expectException(InvalidArgumentException::class);
        $rule->validate(FieldValue::present(FieldPath::fromString('items.0.value'), 1), new RuleContext(['items' => [['a' => 1]]]));
    }
}
