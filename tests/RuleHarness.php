<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;

/** Standalone rule tests and explicit message projection for assertions. */
final class RuleHarness
{
    /** @param array<array-key, mixed> $data */
    public static function validate(RuleInterface $rule, mixed $value, ?string $path = null, array $data = []): true|Violations
    {
        $field = FieldValue::present(FieldPath::fromString($path ?? $rule->name), $value);
        return (new RuleContext(data: $data))->evaluate($rule, $field);
    }

    /** @return array<array-key, non-empty-list<string>> */
    public static function messages(Violations $violations): array
    {
        return MessageFormatter::fromDefaults()->formatAll($violations, 'en_US');
    }

    /** @return list<array{string, list<string>, string, array<string, scalar|null>}> */
    public static function metadata(Violations $violations): array
    {
        return array_map(
            static fn ($violation): array => [
                $violation->path->value,
                $violation->path->segments,
                $violation->messageId,
                $violation->parameters,
            ],
            $violations->items,
        );
    }
}
