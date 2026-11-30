<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Error\Violations;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Exception\ValidationLimitExceededInterface;
use Componenta\Validation\RuleContext;

/** An input check; infrastructure/configuration failures are exceptions. */
interface RuleInterface
{
    public string $name { get; }

    /** @throws ValidationLimitExceededInterface When a resource limit prevents completion. */
    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|Violations;
}
