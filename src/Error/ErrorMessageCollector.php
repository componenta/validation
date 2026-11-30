<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use InvalidArgumentException;
use OutOfBoundsException;
use SplObjectStorage;
use Traversable;

/**
 * Mutable collection of detached messages. Inserting or merging another
 * collector snapshots its tree; custom collector implementations are read
 * through their iterator contract. Message objects remain borrowed.
 */
final class ErrorMessageCollector implements ErrorMessageCollectorInterface
{
    /** @var array<string|int, ErrorMessageInterface|self> */
    private array $entries = [];

    public iterable $messages {
        get => $this->entries;
    }

    public function add(string|int $key, ErrorMessageInterface|ErrorMessageCollectorInterface $message): void
    {
        if ($message instanceof ErrorMessageCollectorInterface) {
            $active = new SplObjectStorage();
            $active[$this] = null;
            $message = self::snapshot($message, $active);
        }
        $this->appendOwned($key, $message);
    }

    /** Merge an independent snapshot; reject invalid/cyclic trees before changing the result. */
    public function merge(ErrorMessageCollectorInterface $other): void
    {
        $incoming = self::snapshot($other, new SplObjectStorage());
        foreach ($incoming->entries as $key => $message) {
            $this->appendOwned($key, $message);
        }
    }

    private function appendOwned(string|int $key, ErrorMessageInterface|self $message): void
    {
        $existing = $this->entries[$key] ?? null;
        if ($existing === null) {
            $this->entries[$key] = $message;
            return;
        }

        if ($existing instanceof self) {
            // Preserve snapshots previously returned from get() or iteration.
            $next = clone $existing;
        } else {
            $next = new self();
            $next->entries[] = $existing;
        }

        if ($message instanceof self) {
            foreach ($message->entries as $index => $child) {
                $next->appendOwned($index, $child);
            }
        } else {
            // Preserve native append semantics unless the numeric index
            // space has reached PHP_INT_MAX. In that case reuse a free
            // non-negative index instead of throwing an engine Error.
            if (array_key_exists(PHP_INT_MAX, $next->entries)) {
                $index = 0;
                while (array_key_exists($index, $next->entries)) {
                    ++$index;
                }
                $next->entries[$index] = $message;
            } else {
                $next->entries[] = $message;
            }
        }

        $this->entries[$key] = $next;
    }

    /** @param SplObjectStorage<ErrorMessageCollectorInterface, null> $active */
    private static function snapshot(ErrorMessageCollectorInterface $source, SplObjectStorage $active): self
    {
        if ($active->offsetExists($source)) {
            throw new InvalidArgumentException('An error collector cannot contain recursive collections.');
        }
        $active[$source] = null;
        try {
            $copy = new self();
            foreach ($source as $key => $message) {
                if ((!is_string($key) && !is_int($key))
                    || (!$message instanceof ErrorMessageInterface && !$message instanceof ErrorMessageCollectorInterface)
                ) {
                    throw new InvalidArgumentException('Invalid entry in an error collector.');
                }
                $copy->appendOwned(
                    $key,
                    $message instanceof ErrorMessageCollectorInterface ? self::snapshot($message, $active) : $message,
                );
            }
            return $copy;
        } finally {
            unset($active[$source]);
        }
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    public function getIterator(): Traversable
    {
        yield from $this->entries;
    }

    public function count(): int
    {
        $count = 0;
        foreach ($this->entries as $message) {
            $count += $message instanceof self ? $message->count() : 1;
        }
        return $count;
    }

    public function has(string|int $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function get(string|int $key): ErrorMessageInterface|ErrorMessageCollectorInterface
    {
        return $this->entries[$key] ?? throw new OutOfBoundsException("Error key '$key' does not exist");
    }

    public function toArray(): array
    {
        $result = [];
        foreach ($this->entries as $key => $message) {
            $result[$key] = $message instanceof self ? $message->toArray() : $message->toString();
        }
        return $result;
    }
}
