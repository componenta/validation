<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\PathSyntax;
use InvalidArgumentException;
use LogicException;
use Traversable;

/** Immutable ordered declaration snapshot.
 * @implements RuleCollectorInterface<RuleInterface>
 */
final readonly class Rules implements RuleCollectorInterface
{
    /** @var array<array-key, RuleInterface> */
    public array $items;

    /** @param iterable<mixed, mixed> $rules */
    public function __construct(iterable $rules)
    {
        // A caller can invoke __construct() again. Inspect actual initialization
        // before consuming any iterable, without reading an uninitialized slot.
        if ((new \ReflectionProperty(self::class, 'items'))->isInitialized($this)) {
            throw new LogicException('Rule collection is already initialized.');
        }
        $owned = [];
        foreach ($rules as $key => $rule) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Rule collection keys must be strings or integers.');
            }
            if (!$rule instanceof RuleInterface) {
                throw new InvalidArgumentException("Rule at key '$key' must implement RuleInterface");
            }
            PathSyntax::parse((string) $key, true);
            $owned[$key] = $rule;
        }
        $this->items = $owned;
    }

    /** Exact declaration lookup; missing declarations return null. */
    public function get(string|FieldPath $path): ?RuleInterface
    {
        return $this->items[(string) $path] ?? null;
    }

    public function has(string|FieldPath $path): bool
    {
        return $this->get($path) !== null;
    }

    public function withRule(string|FieldPath $path, RuleInterface $rule): self
    {
        $items = $this->items;
        $items[(string) $path] = $rule;
        return new self($items);
    }

    /**
     * Replace the entire declaration mapping.
     * @param iterable<mixed, mixed> $rules
     */
    public function withRules(iterable $rules): self
    {
        return new self($rules);
    }

    public function withoutRule(string|FieldPath $path): self
    {
        if (!$this->has($path)) {
            return $this;
        }
        $items = $this->items;
        unset($items[(string) $path]);
        return new self($items);
    }

    /** @return array<array-key, RuleInterface> */
    public function toArray(): array
    {
        return $this->items;
    }

    /** @return Traversable<array-key, RuleInterface> */
    public function getIterator(): Traversable
    {
        yield from $this->items;
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return array<array-key, RuleInterface> */
    public function __serialize(): array
    {
        return $this->items;
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        $this->__construct($data);
    }
}
