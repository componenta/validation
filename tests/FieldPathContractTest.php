<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Internal\FieldResolver;
use Componenta\Validation\Internal\ValidationBudget;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\Rules;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Walker;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FieldPathContractTest extends TestCase
{
    public function testConcretePathRoundTripsLiteralSpecialCharacters(): void
    {
        $path = FieldPath::fromSegments(['user.email', '*', 'a\b', 0, '']);
        self::assertSame(['user.email', '*', 'a\b', '0', ''], $path->segments);
        self::assertSame($path->segments, FieldPath::fromString((string) $path)->segments);
        self::assertSame('user\.email.\*.a\\\\b.0.', (string) $path);
        self::assertSame(['user.email', '*', 'a\b', '0', '', 'next'], $path->child('next')->segments);
    }

    public function testConcretePathPreservesEmptyAndNumericSegments(): void
    {
        self::assertSame([''], FieldPath::fromString('')->segments);
        self::assertSame(['', '0', '', '01', ''], FieldPath::fromString('.0..01.')->segments);
    }

    public function testConcretePathRejectsAnUnescapedWildcard(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FieldPath::fromString('items.*');
    }

    public function testChildPreservesTheParentAndEscapesOnlyTheNewSegment(): void
    {
        $parent = FieldPath::fromString('a\.b.');
        $child = $parent->child(0)->child('01')->child("*.\\")->child("\0\xff");

        self::assertSame(['a.b', ''], $parent->segments);
        self::assertSame('a\.b.', $parent->value);
        self::assertSame(['a.b', '', '0', '01', "*.\\", "\0\xff"], $child->segments);
        self::assertSame('a\.b..0.01.\*\.\\\\.' . "\0\xff", $child->value);
        self::assertEquals($child, unserialize(serialize($child)));
    }

    public function testResolverSeparatesMissingAndExplicitNull(): void
    {
        $data = ['user' => ['email' => null], 'user.email' => 'literal'];
        $nested = FieldResolver::resolve($data, 'user.email');
        $literal = FieldResolver::resolve($data, 'user\.email');
        $missing = FieldResolver::resolve($data, 'user.other');
        self::assertTrue($nested->present);
        self::assertNull($nested->value);
        self::assertSame('literal', $literal->value);
        self::assertFalse($missing->present);
        self::assertNull($missing->value);
    }

    public function testWildcardReferencesBindToMatchingPrefixesOnly(): void
    {
        $data = ['orders' => [1 => ['items' => [3 => ['start' => 5]]]]];
        $current = FieldPath::fromString('orders.1.items.3.end');
        $other = FieldResolver::resolve($data, 'orders.*.items.*.start', $current);
        self::assertTrue($other->present);
        self::assertSame('orders.1.items.3.start', (string) $other->path);
        self::assertSame(5, $other->value);

        $this->expectException(InvalidArgumentException::class);
        FieldResolver::resolve($data, 'unrelated.*.start', $current);
    }

    public function testWalkerDoesNotConflateLiteralAndNestedFields(): void
    {
        $validator = new Validator([
            'user.email' => new Required(),
            'user\.email' => new Required(),
            'items.*.\*' => new Required(),
        ]);

        $errors = $validator->validate([
            'user' => ['email' => 'valid'],
            'user.email' => '',
            'items' => [['*' => ''], ['*' => 'valid']],
        ]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(['user\.email', 'items.0.\*'], array_keys($errors->groupByPath()));
        self::assertTrue($validator->validate([
            'user' => ['email' => 'valid'],
            'user.email' => 'literal',
            'items' => [['*' => 'valid']],
        ]));
    }

    public function testWalkerRetainsPresenceForActualAndSyntheticTargets(): void
    {
        $rules = new Rules(['present' => new Required(), 'missing' => new Required()]);
        $targets = iterator_to_array((new Walker())->walk(['present' => null], $rules, new ValidationBudget()), false);
        self::assertTrue($targets[0]->fieldValue->present);
        self::assertNull($targets[0]->fieldValue->value);
        self::assertFalse($targets[1]->fieldValue->present);
        self::assertSame('missing', (string) $targets[1]->fieldValue->path);
    }

    #[DataProvider('malformedPatterns')]
    public function testPatternSyntaxErrorsRespectSegmentBoundaries(string $pattern, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new Rules([$pattern => new Required()]);
    }

    public static function malformedPatterns(): iterable
    {
        yield 'bad escape in the same segment' => ['items.a*\q', 'Invalid field path escape.'];
        yield 'bad escape in a later segment' => [
            'items.a*.b\q',
            'A wildcard must occupy an entire pattern segment; escape literal stars.',
        ];
    }

    public function testMalformedPatternsFailBeforeValidation(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Validator(['items.a*b' => new Required()]))->validate(['items' => ['a*b' => 'valid']]);
    }
}
