<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Error\Violation;

/**
 * Distinct rule: array elements must be unique.
 *
 * By default uses strict comparison. Can check a specific key in nested arrays.
 *
 * Example:
 *   new Distinct() // [1, 2, 3] OK, [1, 2, 2] FAIL
 *   new Distinct('id') // [{id: 1}, {id: 2}] OK, [{id: 1}, {id: 1}] FAIL
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Distinct implements RuleInterface
{
    public const string NOT_ARRAY_MESSAGE_ID = 'validation.distinct.not_array';
    public const string DUPLICATES_MESSAGE_ID = 'validation.distinct.duplicates';

    public string $name {
        get => 'distinct';
    }

    /**
     * @param string|null $key Key to check in nested arrays (null for direct values)
     * @param bool $strict Use strict comparison
     * @param bool $ignoreCase Ignore case for string comparison
     */
    public function __construct(
        private readonly ?string $key = null,
        private readonly bool $strict = true,
        private readonly bool $ignoreCase = false,
    ) {}

    public function __invoke(#[\SensitiveParameter] mixed $value): bool
    {
        if (!is_array($value)) {
            return false;
        }

        $values = $this->extractValues($value);
        $duplicates = $this->findDuplicates($values);

        return empty($duplicates);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $value = $field->value;
        $violations = [];
        $path = $field->path;

        if (!is_array($value)) {
            $violations[] = new Violation($path, self::NOT_ARRAY_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]);
            return new RuleFailure(...$violations);
        }

        $values = $this->extractValues($value);
        $duplicates = $this->findDuplicates($values);

        if (!empty($duplicates)) {
            $violations[] = new Violation($path, self::DUPLICATES_MESSAGE_ID);
            return new RuleFailure(...$violations);
        }

        return true;
    }

    private function extractValues(array $array): array
    {
        if ($this->key === null) {
            return $array;
        }

        $values = [];
        foreach ($array as $item) {
            if (is_array($item) && array_key_exists($this->key, $item)) {
                $values[] = $item[$this->key];
            }
        }

        return $values;
    }

    private function findDuplicates(array $values): array
    {
        $seen = [];
        $duplicates = [];

        foreach ($values as $value) {
            $normalized = $this->normalize($value);

            foreach ($seen as $seenValue) {
                if ($this->equals($normalized, $seenValue)) {
                    $duplicates[] = $value;
                    break;
                }
            }

            $seen[] = $normalized;
        }

        return array_unique($duplicates, SORT_REGULAR);
    }

    private function normalize(mixed $value): mixed
    {
        if ($this->ignoreCase && is_string($value)) {
            return mb_strtolower($value);
        }
        return $value;
    }

    private function equals(mixed $a, mixed $b): bool
    {
        return $this->strict ? $a === $b : $a == $b;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ARRAY_MESSAGE_ID => 'The value must be an array.',
            self::DUPLICATES_MESSAGE_ID => 'Duplicate values found.',
        ];
    }
}
