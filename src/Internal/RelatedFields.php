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

    public function anyFilled(FieldValue $field, RuleContext $context): bool
    {
        return $this->filled($field, $context) !== [];
    }

    public function allFilled(FieldValue $field, RuleContext $context): bool
    {
        return count($this->filled($field, $context)) === count($this->references);
    }

    /** @return list<string> Configured references to filled fields. */
    public function filled(FieldValue $field, RuleContext $context): array
    {
        $filled = [];
        $seen = [$field->path->value => true];
        foreach ($this->references as $reference) {
            $other = $context->resolve($reference, $field->path);
            if (isset($seen[$other->path->value])) {
                throw new InvalidArgumentException('Related fields must resolve to distinct other fields.');
            }
            $seen[$other->path->value] = true;
            if ($other->present && ValuePresence::isFilled($other->value)) {
                $filled[] = $reference;
            }
        }
        return $filled;
    }
}
