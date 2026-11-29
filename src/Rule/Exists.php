<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;
use Cycle\Database\DatabaseInterface;

final class Exists implements RuleInterface
{
    public const string NOT_EXISTS_MESSAGE_ID = 'validation.exists';

    public string $name {
        get => 'exists';
    }

    public function __construct(
        private readonly DatabaseInterface $db,
        private readonly string $table,
        private readonly string $column = 'id',
    ) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        return $this->db
            ->select($this->column)
            ->from($this->table)
            ->where($this->column, $value)
            ->limit(1)
            ->run()
            ->fetch() !== false;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        if ($this($value)) {
            return true;
        }

        $violations = [];
        $path = $field->path;
        $violations[] = new Violation($path, self::NOT_EXISTS_MESSAGE_ID, [
            'table' => $this->table,
            'column' => $this->column,
        ]);

        return new RuleFailure(...$violations);
    }

    public static function getMessages(): array
    {
        return [self::NOT_EXISTS_MESSAGE_ID => 'The selected :attribute does not exist.'];
    }
}
