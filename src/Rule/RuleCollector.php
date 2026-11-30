<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\PathSyntax;
use OutOfBoundsException;

/**
 * Trait for rule collections implementing RuleCollectorInterface.
 */
trait RuleCollector
{
    /** @var array<array-key, RuleInterface> */
    private array $rules = [];
    private readonly bool $initialized;

    public string $name {
        get => implode('|', array_map(
            static fn(RuleInterface $r): string => $r->name,
            $this->rules
        ));
    }

    /**
     * @param iterable<array-key, mixed> $rules
     */
    public function __construct(iterable $rules)
    {
        if (isset($this->initialized)) {
            throw new \LogicException('Rule collection is already initialized.');
        }
        $owned = [];
        foreach ($rules as $key => $rule) {
            if (!is_int($key) && !is_string($key)) {
                throw new \InvalidArgumentException('Rule collection keys must be strings or integers.');
            }
            if (!$rule instanceof RuleInterface) {
                throw new \InvalidArgumentException("Rule at key '$key' must implement RuleInterface");
            }
            PathSyntax::parse((string) $key, true);
            $owned[$key] = $rule;
        }
        $this->rules = $owned;
        $this->initialized = true;
    }

    /**
     * Returns a new collection with the rule added.
     * The field path or pattern, not the rule's name, identifies the entry.
     */
    public function withRule(string|FieldPath $field, RuleInterface $rule): RuleCollectorInterface
    {
        $path = (string) $field;
        PathSyntax::parse($path, true);
        $copy = clone $this;
        $copy->rules[$path] = $rule;
        return $copy;
    }

    /**
     * Returns a new collection with all provided rules.
     *
     * @param iterable<string, RuleInterface> $rules
     */
    public function withRules(iterable $rules): RuleCollectorInterface
    {
        return new static($rules);
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->rules);
    }

    public function get(string $name): RuleInterface
    {
        if (array_key_exists($name, $this->rules)) {
            return $this->rules[$name];
        }

        throw new OutOfBoundsException("Rule '$name' not found in collection");
    }

    /**
     * @return array<array-key, RuleInterface>
     */
    public function toArray(): array
    {
        return $this->rules;
    }

    /**
     * @return \Generator<array-key, RuleInterface>
     */
    public function getIterator(): \Generator
    {
        foreach ($this->rules as $key => $rule) {
            yield $key => $rule;
        }
    }

    public function count(): int
    {
        return count($this->rules);
    }
}
