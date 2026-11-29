<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Internal\ValidationData;

/**
 * Immutable key-value storage for validation context.
 */
final class Context implements ContextInterface
{
    /** @var array<string, mixed> */
    private array $storedAttributes;
    private ?History $historySnapshot = null;
    private readonly bool $initialized;

    /** @var array<string, mixed> */
    public array $attributes {
        get => $this->historySnapshot === null
            ? $this->storedAttributes
            : $this->storedAttributes + [
                self::PROCESSED_RULES_ATTRIBUTE => $this->historySnapshot->rules,
                self::LAST_PROCESSED_RULE_ATTRIBUTE => $this->historySnapshot->lastRule,
                self::PROCESSED_FIELDS_ATTRIBUTE => $this->historySnapshot->fields,
                self::LAST_PROCESSED_FIELD_ATTRIBUTE => $this->historySnapshot->lastField,
            ];
    }

    public History $history {
        get => $this->historySnapshot ?? new History(
            rules: self::historyValues($this->storedAttributes[self::PROCESSED_RULES_ATTRIBUTE] ?? []),
            fields: self::historyValues($this->storedAttributes[self::PROCESSED_FIELDS_ATTRIBUTE] ?? []),
        );
    }

    /** @param array<string, mixed> $attributes */
    public function __construct(#[\SensitiveParameter] array $attributes = [])
    {
        if (isset($this->initialized)) {
            throw new \LogicException('Context is already initialized.');
        }
        $this->storedAttributes = self::copyAttributes($attributes);
        $this->initialized = true;
    }

    /** @internal Runtime snapshot; legacy history attributes are projected only on demand. */
    public function withHistory(History $history): self
    {
        $new = clone $this;
        foreach (self::historyKeys() as $key) {
            unset($new->storedAttributes[$key]);
        }
        $new->historySnapshot = $history;
        return $new;
    }

    public function withAttributes(#[\SensitiveParameter] array $attributes): ContextInterface
    {
        $new = clone $this;
        if ($this->historySnapshot !== null && array_intersect(array_keys($attributes), self::historyKeys()) !== []) {
            $new->storedAttributes = $this->attributes;
            $new->historySnapshot = null;
        }
        $new->storedAttributes = array_merge($new->storedAttributes, self::copyAttributes($attributes));
        return $new;
    }

    public function withAttribute(string $name, #[\SensitiveParameter] mixed $value): ContextInterface
    {
        return $this->withAttributes([$name => $value]);
    }

    public function withoutAttribute(string $name): ContextInterface
    {
        $new = clone $this;
        if ($this->historySnapshot !== null && in_array($name, self::historyKeys(), true)) {
            $new->storedAttributes = $this->attributes;
            $new->historySnapshot = null;
        }
        unset($new->storedAttributes[$name]);
        return $new;
    }

    public function hasAttribute(string $name): bool
    {
        return ($this->historySnapshot !== null && in_array($name, self::historyKeys(), true))
            || array_key_exists($name, $this->storedAttributes);
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        if ($this->historySnapshot !== null) {
            return match ($name) {
                self::PROCESSED_RULES_ATTRIBUTE => $this->historySnapshot->rules,
                self::PROCESSED_FIELDS_ATTRIBUTE => $this->historySnapshot->fields,
                self::LAST_PROCESSED_RULE_ATTRIBUTE => $this->historySnapshot->lastRule ?? $default,
                self::LAST_PROCESSED_FIELD_ATTRIBUTE => $this->historySnapshot->lastField ?? $default,
                default => $this->storedAttributes[$name] ?? $default,
            };
        }
        return $this->storedAttributes[$name] ?? $default;
    }

    /** @return list<string> */
    private static function historyKeys(): array
    {
        return [
            self::PROCESSED_RULES_ATTRIBUTE,
            self::LAST_PROCESSED_RULE_ATTRIBUTE,
            self::PROCESSED_FIELDS_ATTRIBUTE,
            self::LAST_PROCESSED_FIELD_ATTRIBUTE,
        ];
    }

    /** @return list<string> */
    private static function historyValues(iterable $values): array
    {
        $result = [];
        foreach ($values as $value) {
            $result[] = $value;
        }
        return $result;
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
