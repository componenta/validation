<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Attribute\Field;
use Componenta\Validation\Attribute\WhenCallback;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\IsInt;
use Componenta\Validation\Rule\Required;

function validatePublishedEmail(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): bool
{
    $data = $context->data;

    return ($data['publish'] ?? false) === true;
}

final class NativeWhenCallbackDto
{
    #[Field('summary')]
    #[WhenCallback(static function (\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): bool {
        $data = $context->data;

        return ($data['publish'] ?? false) === true;
    }, then: 'required')]
    public ?string $note = null;

    public function __construct(
        #[WhenCallback(validatePublishedEmail(...), then: 'required|email')]
        public ?string $email = null,
    ) {}
}

final class NativeWhenRuleCallbackDto
{
    #[WhenCallback(
        validatePublishedEmail(...),
        then: self::validatePublishedValue(...),
        else: static function (\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations {
            return (new IsInt(strict: true))->validate($field, $context);
        },
    )]
    public mixed $value = null;

    private static function validatePublishedValue(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
    {
        return (new AllOf(new Required(), new Email()))->validate($field, $context);
    }
}
