<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Internal\ValidationData;

/**
 * Immutable key-value storage for validation context.
 */
final class Context implements ContextInterface
{
    /** @var array<string, mixed> Non-history attributes only. */
    private array $storedAttributes = [];
    private History $historySnapshot;
    private bool $hasRuleHistory = false;
    private bool $hasFieldHistory = false;
    private readonly bool $initialized;

    /** @var array<string, mixed> */
    public array $attributes {
        get {
            $attributes = $this->storedAttributes;
            if ($this->hasRuleHistory) {
                $attributes[self::PROCESSED_RULES_ATTRIBUTE] = $this->historySnapshot->rules;
                $attributes[self::LAST_PROCESSED_RULE_ATTRIBUTE] = $this->historySnapshot->lastRule;
            }
            if ($this->hasFieldHistory) {
                $attributes[self::PROCESSED_FIELDS_ATTRIBUTE] = $this->historySnapshot->fields;
                $attributes[self::LAST_PROCESSED_FIELD_ATTRIBUTE] = $this->historySnapshot->lastField;
            }
            return $attributes;
        }
    }

    public History $history {
        get => $this->historySnapshot;
    }

    /** @param array<string, mixed> $attributes */
    public function __construct(#[\SensitiveParameter] array $attributes = [])
    {
        if (isset($this->initialized)) {
            throw new \LogicException('Context is already initialized.');
        }
        $this->historySnapshot = new History();
        $this->applyAttributes(self::copyAttributes($attributes));
        $this->initialized = true;
    }

    /** Replace the seed history; legacy attributes are derived on demand. */
    public function withHistory(History $history): self
    {
        $new = clone $this;
        $new->historySnapshot = $history;
        $new->hasRuleHistory = true;
        $new->hasFieldHistory = true;
        return $new;
    }

    public function withAttributes(#[\SensitiveParameter] array $attributes): ContextInterface
    {
        $new = clone $this;
        $new->applyAttributes(self::copyAttributes($attributes));
        return $new;
    }

    public function withAttribute(string $name, #[\SensitiveParameter] mixed $value): ContextInterface
    {
        return $this->withAttributes([$name => $value]);
    }

    public function withoutAttribute(string $name): ContextInterface
    {
        $new = clone $this;
        switch ($name) {
            case self::PROCESSED_RULES_ATTRIBUTE:
            case self::LAST_PROCESSED_RULE_ATTRIBUTE:
                $new->historySnapshot = $new->historySnapshot->withRules([]);
                $new->hasRuleHistory = false;
                break;
            case self::PROCESSED_FIELDS_ATTRIBUTE:
            case self::LAST_PROCESSED_FIELD_ATTRIBUTE:
                $new->historySnapshot = $new->historySnapshot->withFields([]);
                $new->hasFieldHistory = false;
                break;
            default:
                unset($new->storedAttributes[$name]);
        }
        return $new;
    }

    public function hasAttribute(string $name): bool
    {
        return match ($name) {
            self::PROCESSED_RULES_ATTRIBUTE, self::LAST_PROCESSED_RULE_ATTRIBUTE => $this->hasRuleHistory,
            self::PROCESSED_FIELDS_ATTRIBUTE, self::LAST_PROCESSED_FIELD_ATTRIBUTE => $this->hasFieldHistory,
            default => array_key_exists($name, $this->storedAttributes),
        };
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return match ($name) {
            self::PROCESSED_RULES_ATTRIBUTE => $this->hasRuleHistory ? $this->historySnapshot->rules : $default,
            self::PROCESSED_FIELDS_ATTRIBUTE => $this->hasFieldHistory ? $this->historySnapshot->fields : $default,
            self::LAST_PROCESSED_RULE_ATTRIBUTE => $this->hasRuleHistory ? $this->historySnapshot->lastRule : $default,
            self::LAST_PROCESSED_FIELD_ATTRIBUTE => $this->hasFieldHistory ? $this->historySnapshot->lastField : $default,
            default => array_key_exists($name, $this->storedAttributes) ? $this->storedAttributes[$name] : $default,
        };
    }

    /** @param array<string, mixed> $attributes */
    private function applyAttributes(#[\SensitiveParameter] array $attributes): void
    {
        $rules = self::updatedHistory($attributes, self::PROCESSED_RULES_ATTRIBUTE, self::LAST_PROCESSED_RULE_ATTRIBUTE, $this->historySnapshot, true);
        $fields = self::updatedHistory($attributes, self::PROCESSED_FIELDS_ATTRIBUTE, self::LAST_PROCESSED_FIELD_ATTRIBUTE, $this->historySnapshot, false);
        if ($rules !== null) {
            $this->historySnapshot = $this->historySnapshot->withRules($rules);
            $this->hasRuleHistory = true;
        }
        if ($fields !== null) {
            $this->historySnapshot = $this->historySnapshot->withFields($fields);
            $this->hasFieldHistory = true;
        }
        unset(
            $attributes[self::PROCESSED_RULES_ATTRIBUTE], $attributes[self::LAST_PROCESSED_RULE_ATTRIBUTE],
            $attributes[self::PROCESSED_FIELDS_ATTRIBUTE], $attributes[self::LAST_PROCESSED_FIELD_ATTRIBUTE],
        );
        $this->storedAttributes = array_replace($this->storedAttributes, $attributes);
    }

    /**
     * A supplied sequence is authoritative. A legacy last-only update appends
     * a new name if needed. Supplying both must agree.
     *
     * @return list<string>|null Null means that neither key was supplied.
     */
    private static function updatedHistory(#[\SensitiveParameter] array $attributes, string $sequenceKey, string $lastKey, History $history, bool $rules): ?array
    {
        $hasSequence = array_key_exists($sequenceKey, $attributes);
        $hasLast = array_key_exists($lastKey, $attributes);
        if (!$hasSequence && !$hasLast) {
            return null;
        }

        if ($hasSequence) {
            $values = $attributes[$sequenceKey];
            if (!is_iterable($values)) {
                throw new \InvalidArgumentException('History attributes require an iterable of strings.');
            }
            $sequence = [];
            foreach ($values as $value) {
                if (!is_string($value)) {
                    throw new \InvalidArgumentException('History attributes require an iterable of strings.');
                }
                $sequence[] = $value;
            }
        } else {
            $sequence = $rules ? $history->rules : $history->fields;
        }

        if ($hasLast) {
            $last = $attributes[$lastKey];
            if ($last !== null && !is_string($last)) {
                throw new \InvalidArgumentException('Last history entry must be a string or null.');
            }
            $currentLast = $sequence === [] ? null : $sequence[array_key_last($sequence)];
            if ($last !== $currentLast) {
                if ($hasSequence || $last === null) {
                    throw new \InvalidArgumentException('Last history entry does not match the sequence.');
                }
                $sequence[] = $last;
            }
        }
        return $sequence;
    }

    /**
     * @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    private static function copyAttributes(#[\SensitiveParameter] array $attributes): array
    {
        foreach (array_keys($attributes) as $key) {
            if (!is_string($key)) {
                throw new \InvalidArgumentException('Context attribute names must be strings.');
            }
        }
        return ValidationData::snapshotArray($attributes);
    }

    public function __debugInfo(): array
    {
        return ['attributeNames' => array_keys($this->attributes)];
    }

    // ========================================================================
    // Static factory methods - create context with specific attribute
    // ========================================================================

    public static function locale(string $locale): ContextInterface
    {
        return new self([self::LOCALE_ATTRIBUTE => $locale]);
    }

    public static function validationData(#[\SensitiveParameter] array $data): ContextInterface
    {
        return new self([self::VALIDATION_DATA_ATTRIBUTE => $data]);
    }

    public static function throwOnFailure(bool $throwOnFailure = true): ContextInterface
    {
        return new self([self::THROW_ON_FAILURE_ATTRIBUTE => $throwOnFailure]);
    }

    public static function stopOnFirstFailure(bool $stopOnFirstFailure = true): ContextInterface
    {
        return new self([self::STOP_ON_FIRST_FAILURE_ATTRIBUTE => $stopOnFirstFailure]);
    }

    public static function currentPath(string $path): ContextInterface
    {
        return new self([self::CURRENT_PATH_ATTRIBUTE => $path]);
    }

    public static function currentField(string $field): ContextInterface
    {
        return new self([self::CURRENT_FIELD_ATTRIBUTE => $field]);
    }

    public static function currentRule(string $rule): ContextInterface
    {
        return new self([self::CURRENT_RULE_ATTRIBUTE => $rule]);
    }

    public static function validationRules(iterable $rules): ContextInterface
    {
        return new self([self::VALIDATION_RULES_ATTRIBUTE => $rules]);
    }

    public static function skipMissingRules(bool $skipMissingRules = true): ContextInterface
    {
        return new self([self::SKIP_MISSING_RULES_ATTRIBUTE => $skipMissingRules]);
    }

    public static function messageFormatter($formatter): ContextInterface
    {
        return new self([self::MESSAGE_FORMATTER_ATTRIBUTE => $formatter]);
    }

    public function withLocale(string $locale): ContextInterface
    {
        return $this->withAttribute(self::LOCALE_ATTRIBUTE, $locale);
    }

    public function withValidationData(#[\SensitiveParameter] array $data): ContextInterface
    {
        return $this->withAttribute(self::VALIDATION_DATA_ATTRIBUTE, $data);
    }

    public function withThrowOnFailure(bool $throwOnFailure = true): ContextInterface
    {
        return $this->withAttribute(self::THROW_ON_FAILURE_ATTRIBUTE, $throwOnFailure);
    }

    public function withStopOnFirstFailure(bool $stopOnFirstFailure = true): ContextInterface
    {
        return $this->withAttribute(self::STOP_ON_FIRST_FAILURE_ATTRIBUTE, $stopOnFirstFailure);
    }

    public function withCurrentPath(string $path): ContextInterface
    {
        return $this->withAttribute(self::CURRENT_PATH_ATTRIBUTE, $path);
    }

    public function withCurrentField(string $field): ContextInterface
    {
        return $this->withAttribute(self::CURRENT_FIELD_ATTRIBUTE, $field);
    }

    public function withCurrentRule(string $rule): ContextInterface
    {
        return $this->withAttribute(self::CURRENT_RULE_ATTRIBUTE, $rule);
    }

    public function withProcessedRules(array $rules): ContextInterface
    {
        return $this->withAttribute(self::PROCESSED_RULES_ATTRIBUTE, $rules);
    }

    public function withLastProcessedRule(string $rule): ContextInterface
    {
        return $this->withAttribute(self::LAST_PROCESSED_RULE_ATTRIBUTE, $rule);
    }

    public function withProcessedFields(array $fields): ContextInterface
    {
        return $this->withAttribute(self::PROCESSED_FIELDS_ATTRIBUTE, $fields);
    }

    public function withLastProcessedField(string $field): ContextInterface
    {
        return $this->withAttribute(self::LAST_PROCESSED_FIELD_ATTRIBUTE, $field);
    }

    public function withValidationRules(iterable $rules): ContextInterface
    {
        return $this->withAttribute(self::VALIDATION_RULES_ATTRIBUTE, $rules);
    }

    public function withSkipMissingRules(bool $skipMissingRules = true): ContextInterface
    {
        return $this->withAttribute(self::SKIP_MISSING_RULES_ATTRIBUTE, $skipMissingRules);
    }

    public function withMessageFormatter($formatter): ContextInterface
    {
        return $this->withAttribute(self::MESSAGE_FORMATTER_ATTRIBUTE, $formatter);
    }
}
