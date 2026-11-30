<?php

declare(strict_types=1);

namespace Componenta\Validation;

use Componenta\Validation\Internal\ValidationData;
use InvalidArgumentException;

/** Configuration for one independent validation run, never execution history. */
final readonly class ValidationOptions
{
    /** @var array<string, mixed> Application-provided metadata. */
    public array $attributes;

    /** @param array<string, mixed> $attributes */
    public function __construct(
        public bool $stopOnFirstFailure = false,
        public bool $skipUnknownFields = true,
        #[\SensitiveParameter] array $attributes = [],
    ) {
        foreach ($attributes as $name => $value) {
            if (!is_string($name)) {
                throw new InvalidArgumentException('Validation attribute names must be strings.');
            }
        }
        $this->attributes = ValidationData::snapshotArray($attributes);
    }

    public function __debugInfo(): array
    {
        return [
            'stopOnFirstFailure' => $this->stopOnFirstFailure,
            'skipUnknownFields' => $this->skipUnknownFields,
            'attributeNames' => array_keys($this->attributes),
        ];
    }
}
