<?php

declare(strict_types=1);

namespace Componenta\Validation;

/** Separately limited work performed by validation rules. */
enum WorkType: int
{
    case RecordLookup = 0;
    case PairwiseComparison = 1;
    case Divisibility = 2;
}
