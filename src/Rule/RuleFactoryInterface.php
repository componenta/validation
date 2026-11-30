<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

/**
 * Factory interface for creating validation rules from string syntax.
 *
 * Supports pipe-separated rule definitions and nested rule structures.
 */
interface RuleFactoryInterface
{
    /**
     * Create rule instance from string definition.
     *
     * Parses string syntax and creates appropriate rule instance with dependencies resolved.
     * Supports single rules, combined rules, and rules with parameters.
     *
     * @param string $definition Rule definition string
     * @return RuleInterface Rule instance
     */
    public function createRule(string $definition): RuleInterface;

    /** Create a registered rule from typed, positional arguments. */
    public function createNamed(string $name, array $arguments = []): RuleInterface;

    /**
     * Create multiple rules from field-to-definition map.
     *
     * @param iterable<array-key, string|RuleInterface> $definitions Map of field paths to rule definitions
     * @return RuleCollectorInterface<RuleInterface> Stable declaration collection
     */
    public function createRules(iterable $definitions): RuleCollectorInterface;
}
