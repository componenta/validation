<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\RulePathMatcher;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\IsArray;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Walker;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Traversable;

final class TraversalContractTest extends TestCase
{
    #[DataProvider('collectorModes')]
    public function testActualAndMissingTargetsRespectSpecificityAndInputOrder(bool $external): void
    {
        $general = new Required();
        $specific = new Email();
        $exact = new IsArray();
        $root = new IsArray();
        $patterns = [
            '*.*.value' => $general,
            'items.*.value' => $specific,
            'items.0.value' => $exact,
            'items' => $root,
            'profile.contact.email' => $general,
            'missing.*.value' => $general,
        ];
        $data = [
            'items' => [0 => ['value' => []], 1 => [], 2 => ['value' => null]],
            'profile' => ['contact' => []],
            'other' => ['raw' => ['value' => 42]],
        ];
        $targets = iterator_to_array((new Walker())->walk($data, self::collector($patterns, $external), new ValidationBudget()), false);
        $observed = array_map(static fn ($target): array => [
            $target->path,
            $target->present,
            $target->value,
            $target->rule,
        ], $targets);

        self::assertSame([
            ['items', true, $data['items'], $root],
            ['items.0.value', true, [], $exact],
            ['items.2.value', true, null, $specific],
            ['other.raw.value', true, 42, $general],
            ['items.1.value', false, null, $specific],
            ['profile.contact.value', false, null, $general],
            ['profile.contact.email', false, null, $general],
        ], $observed);
    }

    #[DataProvider('collectorModes')]
    public function testWildcardAtFinalPositionDoesNotInventKeys(bool $external): void
    {
        $rule = new Required();
        $targets = iterator_to_array((new Walker())->walk(
            ['items' => [], 'scalar' => 'x'],
            self::collector(['items.*' => $rule, 'absent.*' => $rule, 'scalar.child.name' => $rule], $external),
            new ValidationBudget(),
        ), false);
        self::assertSame(['scalar', 'scalar.child.name'], array_map(static fn ($target): string => $target->path, $targets));
        self::assertNull($targets[0]->rule);
        self::assertFalse($targets[1]->present);
        self::assertSame($rule, $targets[1]->rule);
    }

    #[DataProvider('collectorModes')]
    public function testExactLiteralStarDoesNotMatchOtherKeys(bool $external): void
    {
        $literal = new Required();
        $wildcard = new Email();
        $targets = iterator_to_array((new Walker())->walk(
            ['items' => ['*' => ['a.b' => 'literal'], 'other' => ['a.b' => 'other']]],
            self::collector([
                'items.\\*.a\\.b' => $literal,
                'items.*.a\\.b' => $wildcard,
            ], $external),
            new ValidationBudget(),
        ), false);
        self::assertSame(['items.\\*.a\\.b', 'items.other.a\\.b'], array_map(static fn ($target): string => $target->path, $targets));
        self::assertSame($literal, $targets[0]->rule);
        self::assertSame($wildcard, $targets[1]->rule);
    }

    #[DataProvider('collectorModes')]
    public function testFinalWildcardNeverInventsKeysButEscapedLiteralStarsRemainRequired(bool $external): void
    {
        $wildcard = new Required();
        $literal = new Email();
        $rules = self::collector([
            'rows.*.*' => $wildcard,
            'rows.*.\*' => $literal,
            'rows.1.\*' => $literal,
        ], $external);
        $targets = iterator_to_array((new Walker())->walk([
            'rows' => [['*' => 'ok'], ['other' => 1]],
        ], $rules, new ValidationBudget()), false);
        self::assertSame(['rows.0.\*', 'rows.1.other', 'rows.1.\*'], array_map(static fn ($target): string => $target->path, $targets));
        self::assertSame([true, true, false], array_map(static fn ($target): bool => $target->present, $targets));
        self::assertSame([$literal, $wildcard, $literal], array_map(static fn ($target) => $target->rule, $targets));
    }

    public static function collectorModes(): iterable
    {
        yield 'stable' => [false];
        yield 'external' => [true];
    }

    public function testPrefixIndexMatchesAnIndependentSegmentOracle(): void
    {
        // Exercise literal stars, dots, empty and integer-looking segments
        // without deriving the expected answer from the production parser.
        $alphabet = ['a', 'b', '*', 'a.b', 'a\\b', '', '0', '01'];
        $patterns = [
            ['a', 'b'],
            ['a', null, 'a.b'],
            [null, 'a', '*'],
            ['a.b', '', '0'],
            ['*', '01'],
            ['0', null],
            ['b'],
        ];
        $rules = [];
        foreach ($patterns as $pattern) {
            $encoded = implode('.', array_map(
                static fn (?string $segment): string => $segment === null ? '*' : FieldPath::fromSegments([$segment])->value,
                $pattern,
            ));
            $rules[$encoded] = new Required();
        }
        $stable = new RulePathMatcher(new Rules($rules));
        $external = new RulePathMatcher(self::collector($rules, true));
        foreach ($alphabet as $first) {
            foreach ([[$first], ...array_map(static fn (string $second): array => [$first, $second], $alphabet)] as $prefix) {
                $expected = false;
                foreach ($patterns as $pattern) {
                    if (count($pattern) <= count($prefix)) {
                        continue;
                    }
                    $matches = true;
                    foreach ($prefix as $position => $segment) {
                        if ($pattern[$position] !== null && $pattern[$position] !== $segment) {
                            $matches = false;
                            break;
                        }
                    }
                    if ($matches) {
                        $expected = true;
                        break;
                    }
                }
                $path = FieldPath::fromSegments($prefix);
                self::assertSame($expected, $stable->hasDescendant($path), $path->value);
                self::assertSame($expected, $external->hasDescendant($path), $path->value);
            }
        }
    }

    public function testWildcardIndexMatchesIndependentSpecificityAndOrderOracle(): void
    {
        $patterns = [
            [null, '0', 'value'],
            ['items', null, 'value'],
            ['items', '0', null],
            [null, null, 'value'],
            ['other', null, 'value'],
            ['items', null, '*'],
            ['items', null, 'a.b'],
            ['items', null, ''],
            ['items', null, '01'],
            ['items', '0', 'value'],
            ['items', null, 'value', 'leaf'],
            [null, 'a\b', null],
        ];
        $alphabet = ['items', 'other', 'value', '0', '01', '*', 'a.b', 'a\b', ''];
        $encode = static fn (array $segments): string => implode('.', array_map(
            static fn (?string $segment): string => $segment === null
                ? '*'
                : strtr($segment, ['\\' => '\\\\', '.' => '\.', '*' => '\*']),
            $segments,
        ));
        foreach ([$patterns, array_reverse($patterns), array_slice($patterns, 0, 4)] as $ordered) {
            $rules = [];
            foreach ($ordered as $pattern) {
                $rules[$encode($pattern)] = new Required();
            }
            $matchers = [
                new RulePathMatcher(new Rules($rules)),
                new RulePathMatcher(self::collector($rules, true)),
            ];
            foreach ($alphabet as $first) {
                foreach ($alphabet as $second) {
                    foreach ($alphabet as $third) {
                        $path = [$first, $second, $third];
                        $best = null;
                        $specificity = -1;
                        foreach ($ordered as $pattern) {
                            if (count($pattern) !== 3 || !in_array(null, $pattern, true)) {
                                continue;
                            }
                            $score = 0;
                            foreach ($pattern as $position => $segment) {
                                if ($segment === null) {
                                    continue;
                                }
                                if ($segment !== $path[$position]) {
                                    continue 2;
                                }
                                ++$score;
                            }
                            if ($score > $specificity) {
                                $best = $rules[$encode($pattern)];
                                $specificity = $score;
                            }
                        }
                        foreach ($matchers as $matcher) {
                            self::assertSame($best, $matcher->resolveWildcard(FieldPath::fromSegments($path)), $encode($path));
                        }
                    }
                }
            }
        }
    }

    public function testExternalCollectorValidatesAllPathsBeforeYieldingAnyTarget(): void
    {
        $collector = $this->createStub(RuleCollectorInterface::class);
        $collector->method('toArray')->willReturn(['name' => new Required(), 'bad*path' => new Required()]);
        $this->expectException(InvalidArgumentException::class);
        (new Walker())->walk(['name' => 'ok'], $collector, new ValidationBudget())->current();
    }

    public function testManyExactBranchesRemainTraversalOnlyContainersInStrictMode(): void
    {
        $data = [];
        $rules = [];
        for ($i = 0; $i < 200; ++$i) {
            $data['section' . $i] = ['name' => 'ok'];
            $rules['section' . $i . '.name'] = new Required();
        }
        $validator = new Validator($rules);
        self::assertTrue($validator->validate($data, new ValidationOptions(skipUnknownFields: false)));
        $data['section73'] = [];
        $result = $validator->validate($data, new ValidationOptions(skipUnknownFields: false));
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['section73.name'], array_keys($result->groupByPath()));
    }

    #[DataProvider('collectorModes')]
    public function testSharedWildcardParentsPreserveMissingOrderAndSpecificity(bool $external): void
    {
        $required = new Required();
        $exact = new IsArray();
        $rules = self::collector([
            'groups.*.rows.*.a' => $required,
            'groups.*.rows.*.b' => $required,
            'groups.*.rows.*.c' => $required,
            'groups.0.rows.1.b' => $exact,
            'empty.*.a' => $required,
            'empty.*.b' => $required,
        ], $external);
        $data = ['groups' => [
            ['rows' => ['x.y' => ['a' => null, 'b' => 1], 1 => ['a' => 1, 'c' => null], '*' => false]],
            ['rows' => 'not a collection'],
            ['rows' => [['a' => 1, 'b' => null, 'c' => 1]]],
            [],
        ], 'empty' => []];
        $missing = [];
        foreach ((new Walker())->walk($data, $rules, new ValidationBudget()) as $target) {
            if (!$target->present) {
                $missing[] = [$target->path, $target->rule];
            }
        }
        self::assertSame([
            ['groups.0.rows.\*.a', $required],
            ['groups.0.rows.1.b', $exact],
            ['groups.0.rows.\*.b', $required],
            ['groups.0.rows.x\.y.c', $required],
            ['groups.0.rows.\*.c', $required],
        ], $missing);
    }

    #[DataProvider('collectorModes')]
    public function testCachedCommonKeysMustBePresentInEveryParentNotOnlyTheLast(bool $external): void
    {
        $required = new Required();
        $rules = self::collector([
            'rows.*.a' => $required,
            'rows.*.b' => $required,
            'rows.*.c' => $required,
        ], $external);
        // Keep a present in every row, but b and c absent from different
        // earlier rows. A fully populated last row must not hide either.
        $data = ['rows' => [
            'first' => ['a' => 1, 'c' => 3],
            'second' => ['a' => 1, 'b' => 2],
            'last' => ['a' => 1, 'b' => 2, 'c' => 3],
        ]];
        $missing = [];
        foreach ((new Walker())->walk($data, $rules, new ValidationBudget()) as $target) {
            if (!$target->present) {
                $missing[] = [$target->path, $target->rule];
            }
        }
        self::assertSame([
            ['rows.first.b', $required],
            ['rows.second.c', $required],
        ], $missing);
    }

    /** @param array<array-key, RuleInterface> $patterns */
    private static function collector(array $patterns, bool $external): RuleCollectorInterface
    {
        $rules = new Rules($patterns);
        if (!$external) {
            return $rules;
        }
        return new class($rules) implements RuleCollectorInterface {
            public function __construct(private Rules $rules) {}
            public function get(string|FieldPath $path): ?RuleInterface { return $this->rules->get($path); }
            public function toArray(): array { return $this->rules->toArray(); }
            public function count(): int { return $this->rules->count(); }
            public function getIterator(): Traversable { return $this->rules->getIterator(); }
        };
    }
}
