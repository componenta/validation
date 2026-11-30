<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Arrayable\Arrayable;
use Componenta\Validation\Field\FieldPath;
use Countable;
use IteratorAggregate;

/**
 * An ordered collection of field-to-rule declarations.
 *
 * The mapping must remain stable during traversal. All views represent the
 * same declarations, in the same order. Rules themselves may be borrowed
 * application objects; their membership is independent of their internal state.
 *
 * @template T of RuleInterface
 * @extends IteratorAggregate<array-key, T>
 */
interface RuleCollectorInterface extends IteratorAggregate, Countable, Arrayable
{
    /** Exact declaration lookup, not wildcard matching.
     * @return T|null
     */
    public function get(string|FieldPath $path): ?RuleInterface;

    /** @return array<array-key, T> */
    public function toArray(): array;
}
