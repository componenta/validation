<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Context;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;

/** Applies one rule to every array item. */
final class ArrayOf implements RuleInterface
{
    public const string NOT_ARRAY_MESSAGE_ID = 'validation.array_of.not_array';

    public string $name {
        get => 'array_of(' . $this->rule->name . ')';
    }

    public function __construct(private readonly RuleInterface $rule) {}

    public function __invoke(mixed $value): bool
    {
        return $this->validate($value, new Context()) === true;
    }

    public function validate(mixed $value, ContextInterface $context): true|ErrorMessageCollectorInterface
    {
        $collector = new ErrorMessageCollector();
        $path = (string) $context->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, '');

        if (!is_array($value)) {
            $collector->add($path, new ErrorMessage($context, self::NOT_ARRAY_MESSAGE_ID, [
                'type' => get_debug_type($value),
            ]));

            return $collector;
        }

        $hasErrors = false;
        $stopFirst = (bool) $context->getAttribute(
            ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE,
            false,
        );

        foreach ($value as $index => $item) {
            $itemPath = (string) ($context->hasAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE)
                ? FieldPath::fromString($path)->child($index)
                : FieldPath::fromSegments([$index]));
            $itemContext = $context->withAttributes([
                ContextInterface::CURRENT_PATH_ATTRIBUTE => $itemPath,
                ContextInterface::CURRENT_FIELD_ATTRIBUTE => (string) $index,
            ]);
            $result = $this->rule->validate($item, $itemContext);

            if ($result === true) {
                continue;
            }

            $hasErrors = true;
            $collector->merge($result);

            if ($stopFirst) {
                break;
            }
        }

        return $hasErrors ? $collector : true;
    }

    public static function getMessages(): array
    {
        return [
            self::NOT_ARRAY_MESSAGE_ID => 'The value must be an array.',
        ];
    }
}
