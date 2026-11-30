<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Rule\Email;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Walker\Walker;
use PHPUnit\Framework\TestCase;
use Traversable;

final class WalkerContractTest extends TestCase
{
    public function testTraversalChargesEveryVisitInOrderIncludingIntermediateAndMissingPaths(): void
    {
        $budget = new class implements \Componenta\Validation\Walker\TraversalBudgetInterface {
            public array $paths = [];
            public function visit(\Componenta\Validation\Field\FieldPath $path): void
            {
                $this->paths[] = $path->value;
            }
        };
        $rules = new Rules(['items.*.email' => new Required()]);
        $targets = iterator_to_array((new Walker())->walk([
            'items' => [['email' => 'x'], []],
        ], $rules, $budget), false);
        self::assertSame(['items.0.email', 'items.1.email'], array_map(static fn ($target) => $target->path, $targets));
        self::assertSame([
            'items', 'items.0', 'items.0.email', 'items.1',
            'items', 'items.0', 'items.1', 'items.1.email',
        ], $budget->paths);
    }

    public function testEquallySpecificWildcardsKeepTheirRegistrationOrder(): void
    {
        $required = new Required();
        $email = new Email();
        $rules = new Rules(['items.*.value' => $required, '*.0.value' => $email]);
        $targets = (new Walker())->walk(['items' => [['value' => 'present']]], $rules, new ValidationBudget());

        $target = $targets->current();

        self::assertSame('items.0.value', $target->path);
        self::assertSame($required, $target->rule);
    }

    public function testExternalCollectorIsSnapshottedOnceBeforeTraversal(): void
    {
        $required = new Required();
        $email = new Email();
        $rules = new class(new Rules(['items.*.value' => $required])) implements RuleCollectorInterface {
            public function __construct(public Rules $current) {}

            public int $snapshots = 0;

            public function get(string|FieldPath $path): ?RuleInterface
            {
                throw new \LogicException('Traversal must use the stable snapshot.');
            }

            public function toArray(): array
            {
                ++$this->snapshots;
                return $this->current->toArray();
            }

            public function count(): int
            {
                return $this->current->count();
            }

            public function getIterator(): Traversable
            {
                return $this->current->getIterator();
            }
        };
        $targets = (new Walker())->walk(['items' => [['value' => 'first'], ['value' => 'second']]], $rules, new ValidationBudget());
        self::assertSame($required, $targets->current()->rule);

        $rules->current = new Rules(['items.*.value' => $email]);
        $targets->next();

        self::assertSame('items.1.value', $targets->current()->path);
        self::assertSame($required, $targets->current()->rule);
        self::assertSame(1, $rules->snapshots);
    }
}
