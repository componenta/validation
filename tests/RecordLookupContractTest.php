<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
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
        self::assertInstanceOf(Violations::class, (new Validator(['id' => $exists]))->validate([]));
        self::assertInstanceOf(Violations::class, (new Validator(['id' => $unique]))->validate([]));
        self::assertTrue((new Validator(['id' => new Nullable($exists)]))->validate(['id' => null]));
    }

    public function testConfiguredLookupCanBeConstructedThroughNamedFactory(): void
    {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::once())->method('exists')->with(42)->willReturn(true);
        $rule = (new RuleFactory())->createNamed('exists', [$lookup]);
        self::assertTrue((new Validator(['id' => $rule]))->validate(['id' => 42]));
    }

    #[DataProvider('lookupOutcomes')]
    public function testContextualLookupUsesOneQueryAndTheSameResultAsThePredicate(
        string $name,
        int|string $key,
        bool $exists,
        bool $expected,
    ): void {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::exactly(2))->method('exists')->with(self::identicalTo($key))->willReturn($exists);
        $rule = (new RuleFactory())->createNamed($name, [$lookup]);

        self::assertSame($expected, $rule($key));
        $context = new \Componenta\Validation\RuleContext(limits: new \Componenta\Validation\ValidationLimits(maxRecordLookups: 1));
        $field = \Componenta\Validation\Field\FieldValue::present(\Componenta\Validation\Field\FieldPath::fromString('data.id'), $key);
        $result = $context->evaluate($rule, $field);
        if ($expected) {
            self::assertTrue($result);
        } else {
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([['data.id', ['data', 'id'], 'validation.' . $name, []]], RuleHarness::metadata($result));
        }
        self::assertSame(0, $context->budget->remaining(\Componenta\Validation\WorkType::RecordLookup));

        $this->expectException(\Componenta\Validation\Exception\ValidationLimitExceeded::class);
        $this->expectExceptionMessage('Validation resource limit exceeded: maxRecordLookups.');
        $context->evaluate($rule, $field);
    }

    public static function lookupOutcomes(): iterable
    {
        yield 'exists matched integer' => ['exists', 0, true, true];
        yield 'exists missing string' => ['exists', '0', false, false];
        yield 'unique matched integer' => ['unique', 0, true, false];
        yield 'unique missing string' => ['unique', '0', false, true];
    }

    #[DataProvider('databaseDeclarations')]
    public function testDatabaseDeclarationsAndAttributesPreserveConfiguredIdentifiers(
        string $name,
        string $column,
        string $mode,
        bool $found,
    ): void {
        $statement = $this->createMock(StatementInterface::class);
        $statement->expects(self::once())->method('fetch')->willReturn($found ? [$column => 'x'] : false);
        $query = $this->createMock(SelectQuery::class);
        $query->expects(self::once())->method('from')->with('users')->willReturnSelf();
        $query->expects(self::once())->method('where')->willReturnCallback(
            static function ($identifier, $operator, Parameter $parameter) use ($column, $query): SelectQuery {
                self::assertSame($column, $identifier);
                self::assertSame('=', $operator);
                self::assertSame('x', $parameter->getValue());
                return $query;
            },
        );
        $query->expects(self::never())->method('andWhere');
        $query->expects(self::once())->method('limit')->with(1)->willReturnSelf();
        $query->expects(self::once())->method('run')->willReturn($statement);
        $database = $this->createMock(DatabaseInterface::class);
        $database->expects(self::once())->method('select')->with($column)->willReturn($query);
        $factory = new RuleFactory(database: $database);

        $rule = match ($mode) {
            'named' => $factory->createNamed($name, $column === 'id' ? ['users'] : ['users', $column]),
            'parsed' => $factory->createRule($name . '("users"' . ($column === 'id' ? '' : ',"' . $column . '"') . ')'),
            'attribute' => ($name === 'exists'
                ? ($column === 'id' ? new \Componenta\Validation\Attribute\Exists('users') : new \Componenta\Validation\Attribute\Exists('users', $column))
                : ($column === 'id' ? new \Componenta\Validation\Attribute\Unique('users') : new \Componenta\Validation\Attribute\Unique('users', $column))
            )->buildRule($factory),
        };
        $result = (new Validator(['value' => $rule]))->validate(['value' => 'x']);
        if (($name === 'exists') === $found) {
            self::assertTrue($result);
        } else {
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame([['value', ['value'], 'validation.' . $name, []]], RuleHarness::metadata($result));
        }
    }

    public static function databaseDeclarations(): iterable
    {
        foreach (['exists', 'unique'] as $name) {
            foreach (['id', 'email'] as $column) {
                foreach (['named', 'parsed', 'attribute'] as $mode) {
                    foreach ([true, false] as $found) {
                        yield [$name, $column, $mode, $found];
                    }
                }
            }
        }
    }

    #[DataProvider('lookupNames')]
    public function testTableDeclarationRequiresAnExplicitDatabase(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A database or configured record lookup is required.');
        (new RuleFactory())->createNamed($name, ['users']);
    }

    #[DataProvider('lookupNames')]
    public function testConfiguredLookupCannotBeCombinedWithAColumn(string $name): void
    {
        $lookup = $this->createMock(RecordLookupInterface::class);
        $lookup->expects(self::never())->method('exists');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A configured lookup does not accept a column argument.');
        (new RuleFactory())->createNamed($name, [$lookup, 'email']);
    }

    public static function lookupNames(): iterable
    {
        yield ['exists'];
        yield ['unique'];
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
