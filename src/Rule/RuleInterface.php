<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\RuleContext;

/** An input check; infrastructure/configuration failures are exceptions. */
interface RuleInterface
{
    public string $name { get; }

    public function validate(#[\SensitiveParameter] FieldValue $field, #[\SensitiveParameter] RuleContext $context): true|RuleFailure;
}
