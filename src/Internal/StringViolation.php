<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldValue;

/** @internal Diagnostics for a failed string predicate. */
final class StringViolation
{
    private function __construct() {}

    public static function forField(
        #[\SensitiveParameter] FieldValue $field,
        string $notStringId,
        string $invalidId,
    ): Violations {
        if (is_string($field->value)) {
            return new Violations(new Violation($field->path, $invalidId));
        }

        return new Violations(new Violation($field->path, $notStringId, [
            'type' => get_debug_type($field->value),
        ]));
    }
}
