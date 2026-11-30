<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use Componenta\Validation\Field\FieldPath;
use InvalidArgumentException;

/** Detached failure metadata. Never retain input values or execution contexts. */
final readonly class Violation
{
    /** @var array<string, scalar|null> */
    public array $parameters;

    /** @param array<array-key, mixed> $parameters Unchecked metadata; names and values are validated. */
    public function __construct(
        public FieldPath $path,
        public string $messageId,
        #[\SensitiveParameter] array $parameters = [],
    ) {
        if ($messageId === '') {
            throw new InvalidArgumentException('A violation requires a message identifier.');
        }
        $owned = [];
        foreach ($parameters as $name => $value) {
            if (!is_string($name) || preg_match('/\A[a-zA-Z_][a-zA-Z_0-9]*\z/', $name) !== 1
                || (!is_scalar($value) && $value !== null)) {
                throw new InvalidArgumentException('Violation parameters must have identifier names and scalar or null values.');
            }
            $owned[$name] = $value;
        }
        $this->parameters = $owned;
    }

    public function __serialize(): array
    {
        return [$this->path, $this->messageId, $this->parameters];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        if (!array_is_list($data) || count($data) !== 3 || !$data[0] instanceof FieldPath
            || !is_string($data[1]) || !is_array($data[2])
        ) {
            throw new InvalidArgumentException('Invalid serialized violation.');
        }
        $this->__construct($data[0], $data[1], $data[2]);
    }
}
