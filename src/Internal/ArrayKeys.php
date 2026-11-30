<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use InvalidArgumentException;

/** @internal Key membership with PHP array-key semantics. */
final readonly class ArrayKeys
{
    /** @var array<int|string, true> */
    public array $set;

    /** @param array<array-key, mixed> $keys */
    public function __construct(array $keys)
    {
        if (!array_is_list($keys)) {
            throw new InvalidArgumentException('Expected a list of array keys.');
        }
        $set = [];
        foreach ($keys as $key) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Array keys must be integers or strings.');
            }
            if (isset($set[$key])) {
                throw new InvalidArgumentException('Duplicate array key.');
            }
            $set[$key] = true;
        }
        $this->set = $set;
    }
}
