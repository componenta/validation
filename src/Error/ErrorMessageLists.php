<?php

declare(strict_types=1);

namespace Componenta\Validation\Error;

use InvalidArgumentException;
use SplObjectStorage;

/** Stable flat projection of detached error messages, indexed by their actual field paths. */
final class ErrorMessageLists
{
    /** @return array<array-key, non-empty-list<string>> */
    public static function from(ErrorMessageCollectorInterface $collector): array
    {
        $result = [];
        self::append($collector, $result, new SplObjectStorage());
        return $result;
    }

    /** @param array<array-key, non-empty-list<string>> $result
     * @param SplObjectStorage<ErrorMessageCollectorInterface, null> $active
     */
    private static function append(ErrorMessageCollectorInterface $collector, array &$result, SplObjectStorage $active): void
    {
        if ($active->offsetExists($collector)) {
            throw new InvalidArgumentException('An error collector cannot contain recursive collections.');
        }
        $active[$collector] = null;
        try {
            foreach ($collector as $message) {
                if ($message instanceof ErrorMessageCollectorInterface) {
                    self::append($message, $result, $active);
                } elseif ($message instanceof ErrorMessageInterface) {
                    $result[$message->violation->path->value][] = $message->toString();
                } else {
                    throw new InvalidArgumentException('Invalid entry in an error collector.');
                }
            }
        } finally {
            unset($active[$collector]);
        }
    }

    private function __construct() {}
}
