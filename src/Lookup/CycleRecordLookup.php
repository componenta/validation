<?php

declare(strict_types=1);

namespace Componenta\Validation\Lookup;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Parameter;
use InvalidArgumentException;

/**
 * Lookup against a trusted, configured table/column and equality scope.
 * All values are bound parameters. Identifiers are not taken from input data.
 * A uniqueness check is not a replacement for a database unique constraint.
 */
final readonly class CycleRecordLookup implements RecordLookupInterface
{
    /** @var array<string, int|string> */
    private array $scope;
    /** @var array<string, int|string> */
    private array $excluded;

    /**
     * @param array<string, int|string> $scope Additional equality conditions.
     * @param array<string, int|string> $excluded Additional inequality conditions, joined with AND.
     */
    public function __construct(
        private DatabaseInterface $database,
        private string $table,
        private string $column = 'id',
        array $scope = [],
        array $excluded = [],
    ) {
        self::assertIdentifier($table);
        self::assertIdentifier($column);
        $this->scope = self::conditions($scope);
        $this->excluded = self::conditions($excluded);
    }

    /** Return a separately configured lookup excluding a trusted record identifier. */
    public function withExcluded(string $column, int|string $value): self
    {
        return new self($this->database, $this->table, $this->column, $this->scope, array_replace($this->excluded, [$column => $value]));
    }

    public function exists(#[\SensitiveParameter] int|string $value): bool
    {
        $query = $this->database->select($this->column)
            ->from($this->table)
            ->where($this->column, '=', new Parameter($value));
        foreach ($this->scope as $column => $expected) {
            $query->andWhere($column, '=', new Parameter($expected));
        }
        foreach ($this->excluded as $column => $excluded) {
            $query->andWhere($column, '<>', new Parameter($excluded));
        }

        return $query->limit(1)->run()->fetch() !== false;
    }

    private static function assertIdentifier(string $name): void
    {
        if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*\z/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid lookup identifier.');
        }
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @return array<string, int|string>
     */
    private static function conditions(array $conditions): array
    {
        $owned = [];
        foreach ($conditions as $column => $value) {
            if (!is_string($column) || (!is_int($value) && !is_string($value))) {
                throw new InvalidArgumentException('Lookup conditions require identifiers and scalar keys.');
            }
            self::assertIdentifier($column);
            $owned[$column] = $value;
        }
        return $owned;
    }
}
