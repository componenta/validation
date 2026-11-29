<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ConfigKey;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;

/** Evaluates a single rule and exposes formatted errors for existing assertions. */
final class RuleHarness
{
    public static function validate(RuleInterface $rule, mixed $value, ContextInterface $options): true|ErrorMessageCollectorInterface
    {
        $field = FieldValue::present(
            FieldPath::fromString((string) $options->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, $rule->name)),
            $value,
        );
        $context = new RuleContext(
            data: (array) $options->getAttribute(ContextInterface::VALIDATION_DATA_ATTRIBUTE, []),
            stopOnFirstFailure: (bool) $options->getAttribute(ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE, false),
            ruleName: $rule->name,
        );
        $result = $rule->validate($field, $context);
        if ($result === true) {
            return true;
        }

        $errors = new ErrorMessageCollector();
        foreach ($result->violations as $violation) {
            $errors->add((string) $violation->path, new ErrorMessage(
                $violation,
                (string) $options->getAttribute(ContextInterface::LOCALE_ATTRIBUTE, ConfigKey::LOCALE_EN),
                $options->getAttribute(ContextInterface::MESSAGE_FORMATTER_ATTRIBUTE),
            ));
        }
        return $errors;
    }
}
