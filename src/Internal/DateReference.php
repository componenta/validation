<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** @internal A configured absolute/relative reference or a reference to another field. */
final readonly class DateReference
{
    private string|DateTimeImmutable $reference;
    private ?string $field;
    public string $label;

    public function __construct(string|DateTimeInterface $reference)
    {
        $this->reference = is_string($reference) ? $reference : DateTimeImmutable::createFromInterface($reference);
        $this->field = is_string($reference) && str_starts_with($reference, 'field:') ? substr($reference, 6) : null;
        if ($this->field !== null) {
            if ($this->field === '') {
                throw new InvalidArgumentException('A date field reference must not be empty.');
            }
            PathSyntax::parse($this->field, true);
        } elseif (DateValues::parse($this->reference, new DateTimeImmutable('2000-01-01T00:00:00Z')) === null) {
            throw new InvalidArgumentException('Invalid configured date reference.');
        }
        $this->label = $this->field ?? (is_string($this->reference) ? $this->reference : $this->reference->format('Y-m-d H:i:s.uP'));
    }

    public function resolve(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($this->field !== null) {
            return DateValues::parse($context->resolve($this->field, $field->path)->value, $now);
        }
        return $this->configured($now);
    }

    public function configured(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($this->field !== null) {
            return null;
        }
        return DateValues::parse($this->reference, $now)
            ?? throw new InvalidArgumentException('Configured date reference is invalid in the validation timezone.');
    }
}
