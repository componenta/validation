<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Conditions;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Callback;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\When;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** @internal Lowers legacy conditional declarations into the canonical rule tree. */
final class ConditionalRules
{
    private function __construct() {}

    public static function forValue(string $name, string $field, #[\SensitiveParameter] mixed $expected): When
    {
        $condition = Conditions::equals($field, $expected);
        $predicate = match ($name) {
            'required_if', 'required_unless' => new Required(),
            'prohibited_if', 'prohibited_unless' => new Prohibited(),
            default => throw new InvalidArgumentException('Unknown conditional declaration.'),
        };
        $unless = $name === 'required_unless' || $name === 'prohibited_unless';
        $parameters = ['field' => $field];
        if (!$unless) {
            $parameters['value'] = is_scalar($expected) || $expected === null ? $expected : gettype($expected);
        }
        $branch = new Callback(static fn (FieldValue $current): true|RuleFailure =>
            $predicate($current->value)
                ? true
                : new RuleFailure(new Violation($current->path, 'validation.' . $name, $parameters)));
        return new When($unless ? Conditions::not($condition) : $condition, $branch, name: $name);
    }

    /** @param list<string> $fields */
    public static function forPresence(string $name, array $fields): When
    {
        $related = new RelatedFields($fields);
        $condition = match ($name) {
            'required_with' => $related->anyFilled(...),
            'required_with_all' => $related->allFilled(...),
            'required_without' => Conditions::not($related->allFilled(...)),
            'required_without_all' => Conditions::not($related->anyFilled(...)),
            default => throw new InvalidArgumentException('Unknown presence declaration.'),
        };
        $required = new Required();
        $branch = new Callback(static function (FieldValue $field, RuleContext $context) use ($related, $required, $name): true|RuleFailure {
            if ($required($field->value)) {
                return true;
            }
            // Only a failed legacy declaration needs the diagnostic subset.
            // All resolved references have already been checked by the condition.
            $fields = match ($name) {
                'required_with' => $related->filled($field, $context),
                'required_without' => array_diff($related->references, $related->filled($field, $context)),
                default => $related->references,
            };
            return new RuleFailure(new Violation($field->path, 'validation.' . $name, ['fields' => implode(', ', $fields)]));
        });
        return new When($condition, $branch, name: $name);
    }
}
