<?php

declare(strict_types=1);

namespace Componenta\Validation\Formatter;

/** A source of unformatted message templates for explicitly selected locales. */
interface DictionaryInterface
{
    /** Null denotes an absent template, not an empty template or a provider failure. */
    public function find(string $messageId, string $locale): ?string;
}
