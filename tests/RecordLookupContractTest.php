<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Lookup\CycleRecordLookup;
use Componenta\Validation\Lookup\RecordLookupInterface;
use Componenta\Validation\Rule\Exists;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Unique;
use Componenta\Validation\Validator;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Parameter;
use Cycle\Database\Query\SelectQuery;
use Cycle\Database\StatementInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RecordLookupContractTest extends TestCase
{
    public function testRulesOnlyPassSupportedKeysAndNeverSkipAnInvalidValue(): void
    {
        $lookup = new class implements RecordLookupInterface {
            public array $keys = [];
            public function exists(int|string $value): bool
            {
                $this->keys[] = $value;
                return $value === 7;
            }
        };
        $exists = new Exists($lookup);
        $unique = new Unique($lookup);
        foreach ([null, [], ['OR' => ['id' => 7]], new \stdClass(), true, 7.0] as $invalid) {
            self::assertFalse($exists($invalid));
            self::assertFalse($unique($invalid));
        }
        self::assertSame([], $lookup->keys);
        self::assertTrue($exists(7));
        self::assertFalse($exists('7'));
        self::assertFalse($unique(7));
        self::assertTrue($unique('7'));
        self::assertSame([7, '7', 7, '7'], $lookup->keys);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, (new Validator(['id' => $exists]))->validate([]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, (new Validator(['id' => $unique]))->validate([]));
        self::assertTrue((new Validator(['id' => new Nullable($exists)]))->validate(['id' => null]));
    }

    public function testConfiguredLookupCanBeConstructedThroughNamedFactory(): void
    {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::once())->method('exists')->with(42)->willReturn(true);
        $rule = (new RuleFactory())->createNamed('exists', [$lookup]);
        self::assertTrue((new Validator(['id' => $rule]))->validate(['id' => 42]));
    }

    public function testProviderFailureIsNotAUniqueResult(): void
    {
        $failure = new \RuntimeException('Database unavailable.');
        $lookup = $this->createStub(RecordLookupInterface::class);
        $lookup->method('exists')->willThrowException($failure);
        try {
            (new Unique($lookup))('value');
            self::fail('Provider failure was swallowed.');
        } catch (\RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    public function testCycleLookupBindsUntrustedValuesAndConfiguredScope(): void
    {
        $statement = $this->createMock(StatementInterface::class);
        $statement->expects(self::once())->method('fetch')->willReturn(['email' => 'x']);
        $query = $this->createMock(SelectQuery::class);
        $query->expects(self::once())->method('from')->with('users')->willReturnSelf();
        $query->expects(self::once())->method('where')->willReturnCallback(
            static function ($column, $operator, Parameter $parameter) use ($query): SelectQuery {
                self::assertSame('email', $column);
                self::assertSame('=', $operator);
                self::assertSame("x' OR 1=1 --", $parameter->getValue());
                return $query;
            },
        );
        $conditions = [];
        $query->expects(self::exactly(2))->method('andWhere')->willReturnCallback(
            static function ($column, $operator, Parameter $parameter) use ($query, &$conditions): SelectQuery {
                $conditions[] = [$column, $operator, $parameter->getValue()];
                return $query;
            },
        );
        $query->expects(self::once())->method('limit')->with(1)->willReturnSelf();
        $query->expects(self::once())->method('run')->willReturn($statement);
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::once())->method('select')->with('email')->willReturn($query);

        $lookup = (new CycleRecordLookup($db, 'users', 'email', ['tenant_id' => 5]))->withExcluded('id', 9);
        self::assertTrue($lookup->exists("x' OR 1=1 --"));
        self::assertSame([['tenant_id', '=', 5], ['id', '<>', 9]], $conditions);
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidIdentifiersAndConditionsFailBeforeAnyQuery(string $table, string $column, array $scope): void
    {
        $db = $this->createMock(DatabaseInterface::class);
        $db->expects(self::never())->method('select');
        $this->expectException(InvalidArgumentException::class);
        new CycleRecordLookup($db, $table, $column, $scope);
    }

    public static function invalidConfigurations(): iterable
    {
        yield ['users WHERE 1=1', 'id', []];
        yield ['users', 'id OR 1=1', []];
        yield ['users', 'id', ['tenant_id' => ['IN' => [1, 2]]]];
        yield ['users', 'id', ['tenant_id OR 1=1' => 1]];
    }
}
