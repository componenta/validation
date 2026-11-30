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
     * @param iterable<mixed, mixed> $data
     * @return array<array-key, mixed>
     */
    public static function materialize(#[\SensitiveParameter] iterable $data, ?ValidationBudget $budget = null): array
    {
        $budget ??= new ValidationBudget();
        $activeReferences = [];
        /** @var WeakMap<Traversable<mixed, mixed>, array<array-key, mixed>|false> $iterables */
        $iterables = new WeakMap();

        return self::read($data, $activeReferences, $iterables, $budget, 0);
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

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, true> $activeReferences
     */
    private static function inspectArray(
        #[\SensitiveParameter] array $data,
        array &$activeReferences,
        ?ValidationBudget $budget = null,
        int $depth = 0,
        ?BufferedInputCredit $credit = null,
    ): void {
        $budget?->checkDepth($depth);
        foreach ($data as $key => $value) {
            if ($budget !== null && $credit !== null) {
                $budget->bufferedInput($key, $value, $credit);
            }
            if (!is_array($value)) {
                continue;
            }
            $reference = self::enterArrayReference(ReflectionReference::fromArrayElement($data, $key), $activeReferences);
            self::inspectArray($value, $activeReferences, $budget, $depth + 1, $credit);
            if ($reference !== null) {
                unset($activeReferences[$reference]);
            }
        }
    }

    /** @param array<string, true> $activeReferences */
    private static function enterArrayReference(?ReflectionReference $slot, array &$activeReferences): ?string
    {
        $reference = $slot?->getId();
        if ($reference !== null) {
            if (isset($activeReferences[$reference])) {
                throw new InvalidArgumentException('Validation input cannot contain recursive collections.');
            }
            $activeReferences[$reference] = true;
        }
        return $reference;
    }

    /**
     * Detach array references, retaining unchanged arrays and borrowed objects without consuming iterables.
     * @template TKey of array-key
     * @param array<TKey, mixed> $data
     * @return array<TKey, mixed>
     */
    public static function snapshotArray(#[\SensitiveParameter] array $data): array
    {
        $activeReferences = [];
        /** @var WeakMap<Traversable<mixed, mixed>, array<array-key, mixed>|false> $iterables */
        $iterables = new WeakMap();
        // readArray only replaces values at existing keys; it never adds or renames a key.
        /** @var array<TKey, mixed> $snapshot */
        $snapshot = self::readArray($data, $activeReferences, $iterables, false);
        return $snapshot;
    }

    /**
     * @param iterable<mixed, mixed> $data
     * @param array<string, true> $activeReferences
     * @param WeakMap<Traversable<mixed, mixed>, array<array-key, mixed>|false> $iterables
     * @return array<array-key, mixed>
     */
    private static function read(#[\SensitiveParameter] iterable $data, array &$activeReferences, #[\SensitiveParameter] WeakMap $iterables, ValidationBudget $budget, int $depth): array
    {
        $budget->checkDepth($depth);
        if (is_array($data)) {
            return self::readArray($data, $activeReferences, $iterables, budget: $budget, depth: $depth);
        }

        if (isset($iterables[$data])) {
            $result = $iterables[$data];
            if ($result === false) {
                throw new InvalidArgumentException('Validation input cannot contain recursive collections.');
            }

            self::chargeSnapshot($result, $budget, $depth);
            return $result;
        }

        $iterables[$data] = false;

        // Iterators can yield arbitrary keys, unlike PHP arrays. Do not
        // silently coerce null, booleans or floats into different field names.
        $entries = [];
        // Charge all observed array entries against the same run budget.
        // Only retained arrays receive credit in the final pass. Discarded
        // arrays never refund the work already done, even across iterators.
        /** @var array<array-key, BufferedInputCredit> $credits */
        $credits = [];
        foreach ($data as $key => $value) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Validation input keys must be strings or integers.');
            }
            $budget->input($key, $value);
            if (is_array($value)) {
                $credit = new BufferedInputCredit();
                $bufferReferences = $activeReferences;
                self::inspectArray($value, $bufferReferences, $budget, $depth + 1, $credit);
                $credits[$key] = $credit;
            } else {
                unset($credits[$key]);
            }
            $entries[$key] = $value;
        }
        $result = self::readArray($entries, $activeReferences, $iterables, budget: $budget, depth: $depth, countEntries: false, bufferedCredits: $credits);
        $iterables[$data] = $result;

        return $result;
    }

    /**
     * Reused one-shot iterables are read once but charged at each occurrence.
     * @param array<array-key, mixed> $data
     */
    private static function chargeSnapshot(#[\SensitiveParameter] array $data, ValidationBudget $budget, int $depth): void
    {
        $budget->checkDepth($depth);
        foreach ($data as $key => $value) {
            $budget->input($key, $value);
            if (is_array($value)) {
                self::chargeSnapshot($value, $budget, $depth + 1);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, true> $activeReferences
     * @param WeakMap<Traversable<mixed, mixed>, array<array-key, mixed>|false> $iterables
     * @param array<array-key, BufferedInputCredit> $bufferedCredits
     * @return array<array-key, mixed>
     */
    private static function readArray(
        #[\SensitiveParameter] array $data,
        array &$activeReferences,
        #[\SensitiveParameter] WeakMap $iterables,
        bool $materializeIterables = true,
        bool &$changed = false,
        ?ValidationBudget $budget = null,
        int $depth = 0,
        bool $countEntries = true,
        ?BufferedInputCredit $credit = null,
        array $bufferedCredits = [],
    ): array {
        $budget?->checkDepth($depth);
        $replacements = [];
        foreach ($data as $key => $value) {
            if ($countEntries) {
                $budget?->input($key, $value, $credit);
            }
            $slot = ReflectionReference::fromArrayElement($data, $key);
            $replace = $slot !== null;
            if (is_array($value)) {
                $reference = self::enterArrayReference($slot, $activeReferences);
                $nestedChanged = false;
                $value = self::readArray(
                    $value, $activeReferences, $iterables, $materializeIterables, $nestedChanged, $budget, $depth + 1,
                    credit: $countEntries ? $credit : ($bufferedCredits[$key] ?? null),
                );
                $replace = $replace || $nestedChanged;
                if ($reference !== null) {
                    unset($activeReferences[$reference]);
                }
            } elseif ($materializeIterables && $value instanceof Traversable) {
                $value = self::read($value, $activeReferences, $iterables, $budget ?? new ValidationBudget(), $depth + 1);
                $replace = true;
            }

            if ($replace) {
                $replacements[$key] = $value;
            }
        }

        // Copy-on-write already isolates reference-free array slots. Keep
        // their native identity (observable for shared arrays containing NAN).
        // array_replace detaches replaced references without mutating the
        // source slots or moving keys to the end of the array.
        $changed = $replacements !== [];
        return $changed ? array_replace($data, $replacements) : $data;
    }
}
