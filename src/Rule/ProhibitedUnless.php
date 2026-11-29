<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Attribute;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Internal\ValidationData;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Internal\PathSyntax;
use Componenta\Validation\Internal\ValuePresence;

/** A missing reference or strict mismatch activates the condition. */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class ProhibitedUnless implements RuleInterface
{
    public const string MESSAGE_ID = 'validation.prohibited_unless';
    public string $name { get => 'prohibited_unless'; }

    private readonly mixed $expected;

    public function __construct(private readonly string $otherField, #[\SensitiveParameter] mixed $expected)
    {
        if ($otherField === '') {
            throw new \InvalidArgumentException('A field reference is required.');
        }
        PathSyntax::parse($otherField, true);
        $this->expected = ValidationData::snapshotValue($expected);
    }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure
    {
        $other = $context->resolve($this->otherField, $field->path);
        return ($other->present && $other->value === $this->expected) || !ValuePresence::isFilled($field->value)
            ? true
            : new RuleFailure(new Violation($field->path, self::MESSAGE_ID, ['field' => $this->otherField]));
    }

    public static function getMessages(): array
    {
        return [self::MESSAGE_ID => 'This field must be absent or empty unless :field matches the configured value.'];
    }
}
