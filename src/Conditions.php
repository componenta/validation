<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Closure;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\Internal\RelatedFields;
use Componenta\Validation\Internal\ValidationData;
use UnexpectedValueException;

/** Composable contextual predicates. Conditions select rules; they do not produce violations. */
final class Conditions
{
    private function __construct() {}

    /** @return Closure(FieldValue, RuleContext): bool */
    public static function equals(string $field, #[\SensitiveParameter] mixed $value): Closure
    {
        PathSyntax::assertReference($field);
        $expected = ValidationData::snapshotValue($value);

        return static function (#[\SensitiveParameter] FieldValue $current, #[\SensitiveParameter] RuleContext $context) use ($field, $expected): bool {
            $other = $context->resolve($field, $current->path);
            return $other->present && $other->value === $expected;
        };
    }

    /** @return Closure(FieldValue, RuleContext): bool */
    public static function anyFilled(string ...$fields): Closure
    {
        $related = new RelatedFields(array_values($fields));
        return $related->anyFilled(...);
    }

    /** @return Closure(FieldValue, RuleContext): bool */
    public static function allFilled(string ...$fields): Closure
    {
        $related = new RelatedFields(array_values($fields));
        return $related->allFilled(...);
    }

    /**
     * @param callable(FieldValue, RuleContext): mixed $condition
     * @return Closure(FieldValue, RuleContext): bool
     */
    public static function not(callable $condition): Closure
    {
        $predicate = Closure::fromCallable($condition);
        return static function (#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context) use ($predicate): bool {
            $result = $predicate($field, $context);
            if (!is_bool($result)) {
                throw new UnexpectedValueException('Validation condition must return bool.');
            }
            return !$result;
        };
    }
}
