<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use InvalidArgumentException;

final class RuleComposer
{
    public static function all(RuleInterface ...$rules): RuleInterface
    {
        if ($rules === []) {
            throw new InvalidArgumentException('At least one validation rule is required.');
        }
        $rules = array_values($rules);
        return count($rules) === 1 ? $rules[0] : new AllOf(...$rules);
    }

    private function __construct() {}
}
