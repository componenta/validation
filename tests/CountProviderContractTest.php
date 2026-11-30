<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Count;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\RuleContext;
use Countable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class CountProviderContractTest extends TestCase
{
    #[DataProvider('modes')]
    public function testNegativeCardinalityIsAProviderFailure(bool $contextual): void
    {
        $value = new class implements Countable {
            public function count(): int { return -1; }
        };
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Countable returned a negative count.');
        $this->evaluate(new Count(max: 10), $value, $contextual);
    }

    #[DataProvider('modes')]
    public function testProviderIsReadOnceAndInclusiveBoundsArePreserved(bool $contextual): void
    {
        $value = new class implements Countable {
            public int $calls = 0;
            public function count(): int
            {
                return match (++$this->calls) {
                    1 => 2,
                    2 => 3,
                    default => throw new \LogicException('Unexpected repeated count.'),
                };
            }
        };
        $rule = new Count(exact: 2);
        self::assertTrue($this->evaluate($rule, $value, $contextual));
        self::assertSame(1, $value->calls);
        self::assertFalse($this->evaluate($rule, $value, $contextual));
        self::assertSame(2, $value->calls);
    }

    #[DataProvider('modes')]
    public function testProviderExceptionPropagatesUnchanged(bool $contextual): void
    {
        $failure = new \RuntimeException('Count unavailable.');
        $value = new class($failure) implements Countable {
            public function __construct(private \RuntimeException $failure) {}
            public function count(): int { throw $this->failure; }
        };
        try {
            $this->evaluate(new Count(max: 10), $value, $contextual);
            self::fail('Provider exception was swallowed.');
        } catch (\RuntimeException $error) {
            self::assertSame($failure, $error);
        }
    }

    public function testZeroFromCountableIsAValidCardinality(): void
    {
        $value = new class implements Countable {
            public int $calls = 0;
            public function count(): int
            {
                ++$this->calls;
                return 0;
            }
        };
        $rule = new Count(exact: 0);
        self::assertTrue($rule($value));
        self::assertSame(1, $value->calls);
        self::assertTrue($rule->validate(FieldValue::present(FieldPath::fromString('items'), $value), new RuleContext()));
        self::assertSame(2, $value->calls);
    }

    public static function modes(): iterable
    {
        yield 'standalone' => [false];
        yield 'contextual' => [true];
    }

    private function evaluate(Count $rule, Countable $value, bool $contextual): bool
    {
        if (!$contextual) {
            return $rule($value);
        }
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('items'), $value), new RuleContext());
        if ($result === true) {
            return true;
        }
        self::assertInstanceOf(Violations::class, $result);
        self::assertCount(1, $result->items);
        self::assertSame('items', $result->items[0]->path->value);
        self::assertSame(Count::EXACT_MESSAGE_ID, $result->items[0]->messageId);
        self::assertSame(['expected' => 2, 'actual' => 3], $result->items[0]->parameters);
        return false;
    }
}
