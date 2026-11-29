<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/**
 * Conditional validation with two branches based on field value or callback.
 *
 * Usage:
 *   new When('status:published', new Required())
 *   new When(fn($v, $ctx) => ..., new AllOf(new Required(), new IsString()))
 *
 * String condition format: "field:value"
 *   - field: name of another field in the validation data
 *   - value: expected value (auto-cast: "true"->bool, "null"->null, numeric->int/float)
 *   - comparison is strict after converting the expected value
 */
final class When implements RuleInterface
{
    public string $name {
        get => 'when';
    }

    /** @var callable(FieldValue, RuleContext): bool */
    private readonly \Closure $callback;

    /**
     * @param string|callable(FieldValue, RuleContext): bool $condition "field:value" or callable
     * @param RuleInterface $then Rule to apply when condition is true
     * @param RuleInterface|null $else Optional rule when the condition is false
     */
    public function __construct(
        string|callable $condition,
        private readonly RuleInterface $then,
        private readonly ?RuleInterface $else = null,
    ) {
        if (is_string($condition)) {
            if (!str_contains($condition, ':')) {
                throw new \InvalidArgumentException('When condition must be in "field:value" format, got: "' . $condition . '"');
            }

            [$field, $expected] = explode(':', $condition, 2);
            $expected = match (strtolower($expected)) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => is_numeric($expected) ? $expected + 0 : $expected,
            };

            $condition = static function (FieldValue $current, RuleContext $context) use ($field, $expected): bool {
                $other = $context->resolve($field, $current->path);
                return $other->present && $other->value === $expected;
            };
        }

        $this->callback = \Closure::fromCallable($condition);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $condition = ($this->callback)($field, $context);
        if (!is_bool($condition)) {
            throw new \UnexpectedValueException('Validation condition must return bool.');
        }
        if ($condition) {
            return $this->then->validate($field, $context);
        }

        return $this->else?->validate($field, $context) ?? true;
    }
}
