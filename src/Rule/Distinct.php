<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\RuleContext;
use Componenta\Validation\WorkType;

/** Strict uniqueness by default; an optional concrete path selects each item's value. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Distinct implements RuleInterface
{
    public const string NOT_ARRAY_MESSAGE_ID = 'validation.distinct.not_array';
    public const string DUPLICATES_MESSAGE_ID = 'validation.distinct.duplicates';
    public const string MISSING_KEY_MESSAGE_ID = 'validation.distinct.missing_key';
    public const string INVALID_VALUE_MESSAGE_ID = 'validation.distinct.invalid_value';

    private readonly ?FieldPath $key;
    public string $name { get => 'distinct'; }

    public function __construct(
        ?string $key = null,
        private readonly bool $strict = true,
        private readonly bool $ignoreCase = false,
    ) {
        $this->key = $key === null ? null : FieldPath::fromString($key);
    }

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        ValidationData::assertAcyclic($value);
        return $this->failure($value, new RuleContext()) === null;
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations
    {
        $failure = $this->failure($field->value, $context);
        return $failure === null ? true : new Violations(new Violation($field->path, $failure));
    }

    private function failure(#[\SensitiveParameter] mixed $value, RuleContext $context): ?string
    {
        if (!is_array($value)) {
            return self::NOT_ARRAY_MESSAGE_ID;
        }

        $budget = $context->budget;
        $seen = [];
        $complex = [];
        foreach ($value as $item) {
            if ($this->key !== null) {
                if (!is_array($item)) {
                    return self::MISSING_KEY_MESSAGE_ID;
                }
                // Selection is local to this comparison, not a new immutable
                // observation. Copying would change native array identity
                // (notably for shared arrays containing NAN).
                [$present, $item] = FieldResolver::readValue($item, $this->key);
                if (!$present) {
                    return self::MISSING_KEY_MESSAGE_ID;
                }
            }

            if ($this->ignoreCase && is_string($item)) {
                if (!mb_check_encoding($item, 'UTF-8')) {
                    return self::INVALID_VALUE_MESSAGE_ID;
                }
                $item = mb_convert_case($item, MB_CASE_FOLD, 'UTF-8');
            }

            // PHP strict float identity never treats NAN as equal to itself.
            if ($this->strict && is_float($item) && is_nan($item)) {
                continue;
            }

            if ($this->strict && !is_array($item)) {
                $key = match (true) {
                    is_int($item) => 'i:' . $item,
                    is_string($item) => 's:' . $item,
                    is_float($item) => 'f:' . pack('d', $item == 0.0 ? 0.0 : $item),
                    is_bool($item) => $item ? 'b:1' : 'b:0',
                    is_object($item) => 'o:' . spl_object_id($item),
                    is_resource($item), gettype($item) === 'resource (closed)' => 'r:' . (int) $item,
                    default => 'null',
                };
                if (isset($seen[$key])) {
                    return self::DUPLICATES_MESSAGE_ID;
                }
                $seen[$key] = true;
                continue;
            }

            // Array identity and PHP's loose comparison cannot be replaced
            // with serialization or a coercing hash without changing semantics.
            foreach ($complex as $previous) {
                $budget->consume(WorkType::PairwiseComparison);
                if ($this->strict ? $item === $previous : $item == $previous) {
                    return self::DUPLICATES_MESSAGE_ID;
                }
            }
            $complex[] = $item;
        }
        return null;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ARRAY_MESSAGE_ID => 'The value must be an array.',
            self::DUPLICATES_MESSAGE_ID => 'Duplicate values found.',
            self::MISSING_KEY_MESSAGE_ID => 'Every item must contain the selected key.',
            self::INVALID_VALUE_MESSAGE_ID => 'Case-insensitive comparison requires valid UTF-8.',
        ];
    }
}
