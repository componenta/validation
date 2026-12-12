<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Psr\Container\ContainerInterface;

final readonly class TestContainer implements ContainerInterface
{
    /** @param array<string, mixed> $entries */
    public function __construct(private array $entries = []) {}

    /** @param array<string, mixed> $entries */
    public static function value(array $entries = [], ?Config $config = null): ContainerValue
    {
        return new ContainerValue(new self($entries), $config ?? new Config([], new Environment([])));
    }

    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new class("Missing $id") extends \RuntimeException implements \Psr\Container\NotFoundExceptionInterface {};
        }

        return $this->entries[$id];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->entries);
    }
}
