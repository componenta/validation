<?php

namespace Componenta\Validation\Walker;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\RuleInterface;
use InvalidArgumentException;

final readonly class Target
{
    public FieldValue $fieldValue;

    public function __construct(
        public string $field,
        public string $path,
        public ?RuleInterface $rule,
        #[\SensitiveParameter] public mixed $value,
        public bool $present = true,
    ) {
        if (!$present && $value !== null) {
            throw new InvalidArgumentException('A missing target cannot have a value.');
        }
        $concrete = FieldPath::fromString($path);
        $this->fieldValue = $present
            ? FieldValue::present($concrete, $value)
            : FieldValue::missing($concrete);
    }
}
