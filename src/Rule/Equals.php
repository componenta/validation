<?php

namespace Componenta\Validation\Rule;
use Attribute;

use Componenta\Validation\ContextInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/**
 * Equals rule: value must equal another field's value.
 *
 * Uses strict comparison (===) by default.
 *
 * Example:
 *   new Equals('password') // for password_confirmation field
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Equals implements RuleInterface
{
    public const string NOT_EQUAL_MESSAGE_ID = 'validation.equals.not_equal';

    public string $name {
        get => 'equals';
    }

    /**
     * @param string $otherField Field to compare with
     * @param bool $strict Use strict comparison (===)
     */
    public function __construct(
        private readonly string $otherField,
        private readonly bool $strict = true,
    ) {}

    /**
     * Quick check if two values are equal.
     */
    public function __invoke(mixed $value, mixed $other = null): bool
    {
        return $this->strict ? $value === $other : $value == $other;
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        $other = FieldResolver::fromContext($context, $this->otherField);

        if ($other->present && (!($context instanceof RuleContext) || $context->field->present) && $this($value, $other->value)) {
            return true;
        }

        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');
        $collector->add($path, new ErrorMessage($context, self::NOT_EQUAL_MESSAGE_ID, [
            'other' => $this->otherField,
        ]));

        return $collector;
    }

    /**
     * Get value from nested array using dot notation.
     */
    public static function getMessages(): array
    {
        return [
            self::NOT_EQUAL_MESSAGE_ID => 'The value must match :other.',
        ];
    }
}
