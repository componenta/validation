<?php

namespace Componenta\Validation\Rule;
use Attribute;
use Componenta\Number\NumericComparator;

use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/**
 * Positive rule: value must be a positive number.
 *
 * By default, zero is not considered positive.
 */

#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Positive implements RuleInterface
{
    public const string NOT_NUMERIC_MESSAGE_ID = 'validation.positive.not_numeric';
    public const string NOT_POSITIVE_MESSAGE_ID = 'validation.positive.not_positive';

    public string $name {
        get => 'positive';
    }

    /**
     * @param bool $allowZero Allow zero as a valid value
     */
    public function __construct(
        private readonly bool $allowZero = false,
    ) {}

    public function __invoke(mixed $value): bool
    {
        $order = NumericComparator::tryCompare($value, 0);
        return $order !== null && ($this->allowZero ? $order >= 0 : $order > 0);
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');

        $order = NumericComparator::tryCompare($value, 0);
        if ($order === null) {
            $collector->add($path, new ErrorMessage($context, self::NOT_NUMERIC_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));
            return $collector;
        }

        $isValid = $this->allowZero ? $order >= 0 : $order > 0;

        if (!$isValid) {
            $collector->add($path, new ErrorMessage($context, self::NOT_POSITIVE_MESSAGE_ID, [
                'allow_zero' => $this->allowZero ? 'yes' : 'no',
            ]));
            return $collector;
        }

        return true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_NUMERIC_MESSAGE_ID => 'Value must be numeric, :type given.',
            self::NOT_POSITIVE_MESSAGE_ID => 'The value must be positive.',
        ];
    }
}
