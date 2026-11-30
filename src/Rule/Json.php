<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** A syntactically valid UTF-8 JSON document, including scalar JSON values. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Json implements RuleInterface
{
    public const string INVALID_MESSAGE_ID = 'validation.json.invalid';

    public string $name {
        get => 'json';
    }

    /** @var int<1, 2147483647> */
    private readonly int $maxDepth;

    public function __construct(int $maxDepth = 512)
    {
        if ($maxDepth < 1 || $maxDepth > 2147483647) {
            throw new \InvalidArgumentException('Invalid JSON depth limit.');
        }
        $this->maxDepth = $maxDepth;
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        return is_string($value) && json_validate($value, $this->maxDepth);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        return $this($field->value) ? true : new Violations(new Violation($field->path, self::INVALID_MESSAGE_ID));
    }
}
