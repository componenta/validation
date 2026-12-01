<?php

declare(strict_types=1);

namespace Componenta\Validation\Attribute;

use Attribute;
use Componenta\Validation\ValidatorInterface;

/**
 * Attribute linking entity class to its validator.
 *
 * Marks a class as validatable and specifies which validator should be used.
 * Native attribute providers resolve this declaration through configured validator services.
 */
#[Attribute(Attribute::TARGET_CLASS)]
readonly class ValidatedBy
{
    /**
     * @param string $validator Name of a validator class or interface; checked on resolution.
     */
    public function __construct(
        public string $validator,
    ) {}
}
