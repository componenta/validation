<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\GreaterThan;
use Componenta\Validation\Rule\LessThan;
use Componenta\Validation\RuleContext;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderedComparisonContractTest extends TestCase
{
    #[DataProvider('operands')]
    public function testOrderedRulesUseTheSameComparisonAndPreserveDiagnostics(
        mixed $left,
        mixed $right,
        ?int $order,
    ): void {
        $path = FieldPath::fromString('value');
        $field = FieldValue::present($path, $left);
        $context = new RuleContext(
            ['other' => $right],
            now: new DateTimeImmutable('2025-01-01T00:00:00Z'),
        );

        foreach ([
            [new GreaterThan('other'), [1], 'greater_than', 'not_greater'],
            [new GreaterThan('other', orEqual: true), [0, 1], 'greater_than', 'not_greater_or_equal'],
            [new LessThan('other'), [-1], 'less_than', 'not_less'],
            [new LessThan('other', orEqual: true), [-1, 0], 'less_than', 'not_less_or_equal'],
        ] as [$rule, $accepted, $prefix, $failure]) {
            $expected = in_array($order, $accepted, true);
            self::assertSame($expected, $rule($left, $right));
            $result = $rule->validate($field, $context);
            if ($expected) {
                self::assertTrue($result);
                continue;
            }

            self::assertInstanceOf(Violations::class, $result);
            self::assertCount(1, $result);
            self::assertSame('value', $result->items[0]->path->value);
            self::assertSame(
                'validation.' . $prefix . '.' . ($order === null ? 'not_comparable' : $failure),
                $result->items[0]->messageId,
            );
            self::assertSame(['other' => 'other'], $result->items[0]->parameters);
        }
    }

    public static function operands(): iterable
    {
        yield 'large decimal below' => ['900719925474099300001', '900719925474099300002', -1];
        yield 'large decimal above' => ['900719925474099300002', '900719925474099300001', 1];
        yield 'equal decimal representations' => ['1.00e2', 100, 0];
        yield 'negative tiny numbers' => ['-2e-999', '-1e-999', -1];
        yield 'signed zero' => ['-0', 0.0, 0];
        yield 'instants equal across offsets' => [
            new DateTimeImmutable('2025-01-01T01:00:00.123456+01:00'),
            new DateTimeImmutable('2025-01-01T00:00:00.123456Z'),
            0,
        ];
        yield 'instants differ by a microsecond' => [
            new DateTimeImmutable('2025-01-01T00:00:00.123457Z'),
            new DateTimeImmutable('2025-01-01T01:00:00.123456+01:00'),
            1,
        ];
        yield 'mixed domains' => [1700000000, new DateTimeImmutable('2025-01-01T00:00:00Z'), null];
        yield 'infinite number' => [INF, 1, null];
        yield 'not a number' => [1, NAN, null];
        yield 'null' => [null, 1, null];
        yield 'invalid text' => ['not-a-date', 'not-a-date', null];
    }
}
