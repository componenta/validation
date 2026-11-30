<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

enum FactoryAritySample: string
{
    case Ready = 'ready';
}

/** Public declaration boundaries, independently specified rather than reflected from the registry. */
final class RuleFactoryArityContractTest extends TestCase
{
    #[DataProvider('declarations')]
    public function testNamedAndStringDeclarationsAcceptTheirDocumentedArityAndRejectExcess(
        string $name,
        array $minimum,
        ?array $maximum,
        ?array $extended = null,
    ): void {
        $factory = $this->factory();
        foreach ([$minimum, $maximum, $extended] as $arguments) {
            if ($arguments === null) {
                continue;
            }

            $named = $factory->createNamed($name, $arguments);
            $parsed = $factory->createRule(self::definition($name, $arguments));
            self::assertSame($named::class, $parsed::class);
            self::assertSame($named->name, $parsed->name);
        }

        if ($minimum !== []) {
            $insufficient = array_slice($minimum, 0, -1);
            $this->assertArityRejected($factory, $name, $insufficient);
        }
        if ($maximum !== null) {
            $this->assertArityRejected($factory, $name, [...$maximum, null]);
        }
    }

    /** @return iterable<string, array{string, list<mixed>, ?list<mixed>, 3?: list<mixed>}> */
    public static function declarations(): iterable
    {
        foreach ([
            'required', 'present', 'missing', 'is_null', 'not_null', 'filled',
            'accepted', 'declined', 'prohibited', 'ascii', 'lowercase', 'uppercase',
            'hostname', 'mac_address', 'hex_color', 'semver', 'ulid', 'luhn',
            'isbn', 'bic', 'country', 'currency', 'language', 'locale', 'iban',
            'image', 'string', 'numeric', 'email', 'date_time', 'time', 'timezone',
            'uploaded_file', 'password',
        ] as $name) {
            yield $name => [$name, [], []];
        }

        foreach (['int', 'array', 'float', 'boolean', 'alpha', 'alpha_num', 'alpha_dash', 'positive', 'negative', 'date'] as $name) {
            yield $name => [$name, [], [true]];
        }

        foreach (['allof', 'oneof', 'sequential'] as $name) {
            yield $name => [$name, [new Required()], null, [new Required(), new Required()]];
        }
        foreach (['arrayof', 'nullable', 'sometimes'] as $name) {
            yield $name => [$name, [new Required()], [new Required()]];
        }

        foreach (['starts_with', 'ends_with', 'contains', 'file_extension'] as $name) {
            yield $name => [$name, ['png'], null, ['png', 'jpg']];
        }

        foreach (['required_with', 'required_with_all', 'required_without', 'required_without_all', 'exactly_one', 'at_least_one', 'mutually_exclusive'] as $name) {
            yield $name => [$name, ['a'], null, ['a', 'b']];
        }

        foreach (['required_if', 'required_unless', 'prohibited_if', 'prohibited_unless'] as $name) {
            yield $name => [$name, ['other', true], ['other', true]];
        }

        foreach (['equals', 'not_equals', 'gt', 'lt'] as $name) {
            yield $name => [$name, ['other'], ['other', true]];
        }
        foreach (['gte', 'lte'] as $name) {
            yield $name => [$name, ['other'], ['other']];
        }

        foreach (['before', 'after'] as $name) {
            yield $name => [$name, ['2025-01-01'], ['2025-01-01', true, 1]];
        }
        foreach (['before_or_equal', 'after_or_equal'] as $name) {
            yield $name => [$name, ['2025-01-01'], ['2025-01-01', 1]];
        }

        foreach (['regex', 'not_regex'] as $name) {
            yield $name => [$name, ['~^ok$~'], ['~^ok$~', 'custom.rule']];
        }
        foreach (['digits', 'decimal'] as $name) {
            yield $name => [$name, [1], [1, 3]];
        }
        foreach (['length', 'count'] as $name) {
            yield $name => [$name, [1], [null, null, 2]];
        }

        yield 'in' => ['in', ['one'], null, ['one', 2, null, false]];
        yield 'not_in' => ['not_in', ['one'], null, ['one', 2, null, false]];
        yield 'literal' => ['literal', [null], [null]];
        yield 'multiple_of' => ['multiple_of', [2], [2]];
        yield 'json' => ['json', [], [16]];
        yield 'enum' => ['enum', [FactoryAritySample::class], [FactoryAritySample::class]];
        yield 'url' => ['url', [], null, ['https', 'ftp']];
        yield 'uuid' => ['uuid', [], [null, true, true]];
        yield 'ip' => ['ip', [], [4]];
        yield 'cidr' => ['cidr', [], [4, true]];
        yield 'phone' => ['phone', [], ['GB']];
        yield 'confirmed' => ['confirmed', [], ['other']];
        yield 'range' => ['range', [1], [1, 3]];
        yield 'min' => ['min', [1], [1]];
        yield 'max' => ['max', [3], [3]];
        yield 'date_range' => ['date_range', ['2025-01-01'], ['2025-01-01', '2025-12-31', 'UTC']];
        yield 'date_format' => ['date_format', ['Y-m-d'], ['Y-m-d']];
        yield 'filled_fields' => ['filled_fields', [1, null, 'a'], null, [1, 2, 'a', 'b']];
        yield 'required_keys' => ['required_keys', ['a'], null, ['a', 0]];
        yield 'allowed_keys' => ['allowed_keys', [], null, ['a', 0]];
        yield 'distinct' => ['distinct', [], ['id', true, false]];
        yield 'when' => ['when', ['other', true, new Required()], ['other', true, new Required(), null]];
        yield 'exclude_if' => ['exclude_if', ['other', true, new Required()], ['other', true, new Required()]];
        yield 'image_dimensions' => ['image_dimensions', [1], [1, 100, 1, 100, 10000]];
        yield 'aspect_ratio' => ['aspect_ratio', [16, 9], [16, 9]];
        yield 'file_size' => ['file_size', [100], [100, 1]];
        yield 'mime_type' => ['mime_type', ['image/png'], null, ['image/png', 'image/jpeg']];
        yield 'file' => ['file', [], null, [100, 'image/png', 'image/jpeg']];
        yield 'exists' => ['exists', ['users'], ['users', 'email']];
        yield 'unique' => ['unique', ['users'], ['users', 'email']];
    }

    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentTypeIsRejectedAtTheFactoryBoundary(string $name, array $arguments, int $position): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid argument ' . $position . ' for ' . $name . '.');
        $this->factory()->createNamed($name, $arguments);
    }

    public static function invalidArguments(): iterable
    {
        yield 'record lookup empty table' => ['exists', [''], 1];
        yield 'record lookup arbitrary object' => ['unique', [new \stdClass()], 1];
        yield 'record lookup invalid column type' => ['exists', ['users', 1], 2];
        yield 'MIME wrong object' => ['mime_type', [new \stdClass()], 1];
        yield 'MIME empty string' => ['mime_type', [''], 1];
        yield 'MIME invalid second type' => ['mime_type', ['image/png', false], 2];
        yield 'date empty reference' => ['before', [''], 1];
        yield 'date integer reference' => ['after', [42], 1];
        yield 'absolute date boolean' => ['date_range', [false], 1];
        yield 'absolute date arbitrary object' => ['date_range', [new \stdClass()], 1];
        yield 'file empty size' => ['file_size', [''], 1];
        yield 'file float size' => ['file_size', [1.0], 1];
        yield 'file invalid minimum' => ['file_size', [100, false], 2];
        yield 'array key null' => ['required_keys', [null], 1];
        yield 'array key boolean' => ['allowed_keys', [true], 1];
        yield 'value NaN' => ['literal', [NAN], 1];
        yield 'value infinite float' => ['in', [INF], 1];
        yield 'value arbitrary object' => ['not_in', [new \stdClass()], 1];
        yield 'nested rule string' => ['arrayof', ['required'], 1];
        yield 'conditional rule invalid else' => ['when', ['other', true, new Required(), false], 4];
        yield 'field empty' => ['equals', [''], 1];
        yield 'field invalid scalar' => ['required_with', [1], 1];
        yield 'field invalid variadic type' => ['filled_fields', [1, 2, 'a', false], 4];
    }

    private function factory(): RuleFactory
    {
        return new RuleFactory(
            database: $this->createStub(DatabaseInterface::class),
            detector: $this->createStub(MimeTypeDetectorInterface::class),
            passwordValidator: $this->createStub(PasswordValidatorInterface::class),
        );
    }

    /** @param list<mixed> $arguments */
    private static function definition(string $name, array $arguments): string
    {
        return $name . '(' . implode(',', array_map(
            static fn (mixed $argument): string => $argument instanceof RuleInterface
                ? $argument->name
                : json_encode($argument, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            $arguments,
        )) . ')';
    }

    /** @param list<mixed> $arguments */
    private function assertArityRejected(RuleFactory $factory, string $name, array $arguments): void
    {
        foreach ([
            fn () => $factory->createNamed($name, $arguments),
            fn () => $factory->createRule(self::definition($name, $arguments)),
        ] as $create) {
            try {
                $create();
                self::fail('Unexpected argument count accepted by ' . $name);
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid number of arguments for ' . $name . '.', $exception->getMessage());
            }
        }
    }
}
