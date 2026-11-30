<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;
use InvalidArgumentException;

/** @internal A non-empty set of distinct field references. */
final readonly class RelatedFields
{
    /** @var non-empty-list<string> */
    public array $references;

    /** @param string|array<array-key, mixed> $fields */
    public function __construct(string|array $fields)
    {
        $fields = is_string($fields) ? [$fields] : $fields;
        if ($fields === [] || !array_is_list($fields)) {
            throw new InvalidArgumentException('Expected a non-empty list of field references.');
        }
        $references = [];
        $seen = [];
        foreach ($fields as $reference) {
            if (!is_string($reference) || $reference === '') {
                throw new InvalidArgumentException('Expected a non-empty field reference.');
            }
            PathSyntax::parse($reference, true);
            if (isset($seen[$reference])) {
                throw new InvalidArgumentException('Duplicate field reference.');
            }
            $seen[$reference] = true;
            $references[] = $reference;
        }
        $this->references = $references;
    }

    public function anyFilled(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): bool
    {
        return $this->countFilled($field, $context) !== 0;
    }

    public function allFilled(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): bool
    {
        return $this->countFilled($field, $context) === count($this->references);
    }

    /** Count filled references, resolving all of them to detect duplicate concrete paths. */
    public function countFilled(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): int
    {
        $filled = 0;
        $seen = [$field->path->value => true];
        foreach ($this->references as $reference) {
            $other = $context->resolve($reference, $field->path);
            if (isset($seen[$other->path->value])) {
                throw new InvalidArgumentException('Related fields must resolve to distinct other fields.');
            }
            $seen[$other->path->value] = true;
            if ($other->present && ValuePresence::isFilled($other->value)) {
                ++$filled;
            }
        }
        return $filled;
    }
}
