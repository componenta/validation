<?php

declare(strict_types=1);

namespace Componenta\Validation\Rule;

/** @implements RuleCollectorInterface<RuleInterface> */
final class Rules implements RuleCollectorInterface
{
    use RuleCollector;
}
