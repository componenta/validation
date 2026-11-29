<?php

declare(strict_types=1);

namespace Componenta\Validation\Walker;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\RuleInterface;

/** A rule associated with one immutable field observation. */
final class Target
{
    public string $field {
        get => $this->fieldValue->path->segments[array_key_last($this->fieldValue->path->segments)];
    }

    public string $path {
        get => $this->fieldValue->path->value;
    }

    public mixed $value {
        get => $this->fieldValue->value;
    }

    public bool $present {
        get => $this->fieldValue->present;
    }

    public function __construct(
        public readonly FieldValue $fieldValue,
        public readonly ?RuleInterface $rule,
    ) {}

    public function __debugInfo(): array
    {
        return ['fieldValue' => $this->fieldValue, 'rule' => $this->rule?->name];
    }
}
