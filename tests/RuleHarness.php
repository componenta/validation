<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;

/** Standalone rule tests and explicit message projection for assertions. */
final class RuleHarness
{
    public static function validate(RuleInterface $rule, mixed $value, ContextInterface $options): true|Violations
    {
        $field = FieldValue::present(
            FieldPath::fromString((string) $options->getAttribute(ContextInterface::CURRENT_PATH_ATTRIBUTE, $rule->name)),
            $value,
        );
        $context = new RuleContext(
            data: (array) $options->getAttribute(ContextInterface::VALIDATION_DATA_ATTRIBUTE, []),
            stopOnFirstFailure: (bool) $options->getAttribute(ContextInterface::STOP_ON_FIRST_FAILURE_ATTRIBUTE, false),
        );
        return $context->evaluate($rule, $field);
    }

    /** @return array<array-key, non-empty-list<string>> */
    public static function messages(Violations $violations): array
    {
        return MessageFormatter::fromDefaults()->formatAll($violations, 'en_US');
    }
}
