<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Immutable snapshot of a single field execution.
 *
 * ContextInterface is implemented during the v4 rule-contract migration.
 * Legacy attribute operations return independent snapshots; rules should use
 * the typed properties and resolve() rather than editing execution state.
 */
final class RuleContext implements ContextInterface
{
    /** @var array<array-key, mixed> Materialized input; object values are borrowed. */
    public readonly array $data;
    public readonly History $history;
    public readonly bool $stopOnFirstFailure;
    public readonly string $ruleName;
    /** @var array<array-key, RuleInterface> */
    public readonly array $rules;

    private readonly DateTimeImmutable $referenceTime;

    /** Legacy attribute projection, including the typed execution metadata. */
    public array $attributes {
        get => $this->snapshot->attributes;
    }

    public DateTimeImmutable $now {
        get => DateTimeImmutable::createFromInterface($this->referenceTime);
    }

    /** @internal Constructed by Validator from its prepared execution snapshot. */
    public function __construct(
        #[\SensitiveParameter] private readonly Context $snapshot,
        public readonly FieldValue $field,
        DateTimeInterface $referenceTime,
    ) {
        $this->data = (array) $snapshot->getAttribute(self::VALIDATION_DATA_ATTRIBUTE, []);
        $this->history = $snapshot->history;
        $this->stopOnFirstFailure = (bool) $snapshot->getAttribute(self::STOP_ON_FIRST_FAILURE_ATTRIBUTE, false);
        $this->ruleName = (string) $snapshot->getAttribute(self::CURRENT_RULE_ATTRIBUTE, '');
        $rules = $snapshot->getAttribute(self::VALIDATION_RULES_ATTRIBUTE, []);
        $this->rules = $rules instanceof RuleCollectorInterface ? $rules->toArray() : (array) $rules;
        $this->referenceTime = DateTimeImmutable::createFromInterface($referenceTime);
    }

    public function resolve(string|FieldPath $path, ?FieldPath $relativeTo = null): FieldValue
    {
        return FieldResolver::resolve($this->data, $path, $relativeTo ?? $this->field->path);
    }

    public function withAttributes(#[\SensitiveParameter] array $attributes): ContextInterface
    {
        /** @var Context $snapshot */
        $snapshot = $this->snapshot->withAttributes($attributes);
        return $this->withSnapshot($snapshot);
    }

    public function withAttribute(string $name, #[\SensitiveParameter] mixed $value): ContextInterface
    {
        return $this->withAttributes([$name => $value]);
    }

    public function withoutAttribute(string $name): ContextInterface
    {
        /** @var Context $snapshot */
        $snapshot = $this->snapshot->withoutAttribute($name);
        return $this->withSnapshot($snapshot);
    }

    private function withSnapshot(Context $snapshot): self
    {
        $path = (string) $snapshot->getAttribute(self::CURRENT_PATH_ATTRIBUTE, (string) $this->field->path);
        $data = (array) $snapshot->getAttribute(self::VALIDATION_DATA_ATTRIBUTE, []);
        $field = $path === (string) $this->field->path && $data === $this->data
            ? $this->field
            : FieldResolver::resolve($data, FieldPath::fromString($path));
        return new self($snapshot, $field, $this->referenceTime);
    }

    public function hasAttribute(string $name): bool
    {
        return $this->snapshot->hasAttribute($name);
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return $this->snapshot->getAttribute($name, $default);
    }

    public function __debugInfo(): array
    {
        return ['field' => $this->field, 'ruleName' => $this->ruleName, 'history' => $this->history];
    }

    public function __serialize(): array
    {
        throw new \LogicException('Rule execution contexts cannot be serialized.');
    }

    public function __unserialize(array $data): void
    {
        throw new \LogicException('Rule execution contexts cannot be unserialized.');
    }
}
