<?php

namespace Componenta\Validation\Rule;
use Attribute;
use Componenta\Number\NumberParser;

use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/**
 * IsInt rule: value must be an integer.
 *
 * Accepts:
 * - PHP int type
 * - Finite integral values representable as a native PHP int, including decimal/exponent strings.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class IsInt implements RuleInterface
{
    public const string NOT_INT_MESSAGE_ID = 'validation.is_int.not_int';

    public string $name {
        get => 'is_int';
    }

    /**
     * @param bool $strict Only accept PHP int type (not numeric strings)
     */
    public function __construct(
        private readonly bool $strict = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        return $this->strict
            ? is_int($value)
            : NumberParser::tryParseInt($value) !== null;
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        if ($this($value)) {
            return true;
        }

        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');
        $collector->add($path, new ErrorMessage($context, self::NOT_INT_MESSAGE_ID, [
            'type' => get_debug_type($value),
        ]));

        return $collector;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_INT_MESSAGE_ID => 'The value must be an integer.',
        ];
    }
}
