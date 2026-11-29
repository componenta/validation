<?php

declare(strict_types=1);

namespace Componenta\Validation\Internal;

use InvalidArgumentException;
use ReflectionReference;
use Traversable;
use WeakMap;

/** @internal */
final class ValidationData
{
    /**
     * @param iterable<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public static function materialize(#[\SensitiveParameter] iterable $data): array
    {
        $activeReferences = [];
        /** @var WeakMap<Traversable<array-key, mixed>, array<array-key, mixed>|false> $iterables */
        $iterables = new WeakMap();

        return self::read($data, $activeReferences, $iterables);
    }

    /** Own array values without consuming or cloning borrowed objects and resources. */
    public static function snapshotValue(#[\SensitiveParameter] mixed $value): mixed
    {
        return is_array($value) ? self::snapshotArray($value) : $value;
    }

    /**
     * Check a raw predicate argument without changing native array identity
     * or consuming borrowed objects. PHP cannot safely compare cyclic arrays.
     */
    public static function assertAcyclic(#[\SensitiveParameter] mixed $value): void
    {
        if (is_array($value)) {
            $activeReferences = [];
            self::inspectArray($value, $activeReferences);
        }
    }

    /** @param array<string, true> $activeReferences */
    private static function inspectArray(#[\SensitiveParameter] array $data, array &$activeReferences): void
    {
        foreach ($data as $key => $value) {
            if (!is_array($value)) {
                continue;
            }
            $reference = self::enterArrayReference($data, $key, $activeReferences);
            self::inspectArray($value, $activeReferences);
            if ($reference !== null) {
                unset($activeReferences[$reference]);
            }
        }
    }

    /** @param array<string, true> $activeReferences */
    private static function enterArrayReference(#[\SensitiveParameter] array $data, int|string $key, array &$activeReferences): ?string
    {
        $reference = ReflectionReference::fromArrayElement($data, $key)?->getId();
        if ($reference !== null) {
            if (isset($activeReferences[$reference])) {
                throw new InvalidArgumentException('Validation input cannot contain recursive collections.');
            }
            $activeReferences[$reference] = true;
        }
        return $reference;
    }

    /** Copy array slots recursively, retaining object and resource identities without consuming iterables. */
    public static function snapshotArray(#[\SensitiveParameter] array $data): array
    {
        $activeReferences = [];
        return self::readArray($data, $activeReferences, new WeakMap(), false);
    }

    /**
     * @param iterable<array-key, mixed> $data
     * @param array<string, true> $activeReferences
     * @param WeakMap<Traversable<array-key, mixed>, array<array-key, mixed>|false> $iterables
     * @return array<array-key, mixed>
     */
    private static function read(#[\SensitiveParameter] iterable $data, array &$activeReferences, WeakMap $iterables): array
    {
        if (is_array($data)) {
            return self::readArray($data, $activeReferences, $iterables);
        }

        if (isset($iterables[$data])) {
            $result = $iterables[$data];
            if ($result === false) {
                throw new InvalidArgumentException('Validation input cannot contain recursive collections.');
            }

            return $result;
        }

        $iterables[$data] = false;

        // Iterators can yield arbitrary keys, unlike PHP arrays. Do not
        // silently coerce null, booleans or floats into different field names.
        $entries = [];
        foreach ($data as $key => $value) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Validation input keys must be strings or integers.');
            }
            $entries[$key] = $value;
        }
        $result = self::readArray($entries, $activeReferences, $iterables);
        $iterables[$data] = $result;

        return $result;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, true> $activeReferences
     * @param WeakMap<Traversable<array-key, mixed>, array<array-key, mixed>|false> $iterables
     * @return array<array-key, mixed>
     */
    private static function readArray(#[\SensitiveParameter] array $data, array &$activeReferences, WeakMap $iterables, bool $materializeIterables = true): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $reference = self::enterArrayReference($data, $key, $activeReferences);

                $value = self::readArray($value, $activeReferences, $iterables, $materializeIterables);
                if ($reference !== null) {
                    unset($activeReferences[$reference]);
                }
            } elseif ($materializeIterables && $value instanceof Traversable) {
                $value = self::read($value, $activeReferences, $iterables);
            }

            $result[$key] = $value;
        }

        return $result;
    }
}
