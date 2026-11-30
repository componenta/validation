<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Uuid;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UuidRuleContractTest extends TestCase
{
    #[DataProvider('values')]
    public function testUuidPredicateAndValidatorAgree(Uuid $rule, mixed $value, bool $expected): void
    {
        self::assertSame($expected, $rule($value));
        $result = (new Validator(['id' => $rule]))->validate(['id' => $value]);
        if ($expected) {
            self::assertTrue($result);
        } else {
            self::assertInstanceOf(Violations::class, $result);
        }
    }

    public static function values(): iterable
    {
        foreach (range(1, 8) as $version) {
            $value = '550e8400-e29b-' . $version . '1d4-a716-446655440000';
            yield 'version ' . $version => [new Uuid($version), $value, true];
        }
        yield 'uppercase' => [new Uuid(4), '550E8400-E29B-41D4-A716-446655440000', true];
        yield 'wrong version' => [new Uuid(4), '550e8400-e29b-71d4-a716-446655440000', false];
        yield 'unassigned version' => [new Uuid(), '550e8400-e29b-91d4-a716-446655440000', false];
        yield 'wrong variant NCS' => [new Uuid(), '550e8400-e29b-41d4-1716-446655440000', false];
        yield 'wrong variant Microsoft' => [new Uuid(), '550e8400-e29b-41d4-c716-446655440000', false];
        yield 'wrong variant future' => [new Uuid(), '550e8400-e29b-41d4-f716-446655440000', false];
        yield 'surrounding whitespace' => [new Uuid(), ' 550e8400-e29b-41d4-a716-446655440000', false];
        yield 'newline' => [new Uuid(), "550e8400-e29b-41d4-a716-446655440000\n", false];
        yield 'nil denied by default' => [new Uuid(), '00000000-0000-0000-0000-000000000000', false];
        yield 'nil with version' => [new Uuid(4), '00000000-0000-0000-0000-000000000000', false];
        yield 'nil allowed' => [new Uuid(allowNil: true), '00000000-0000-0000-0000-000000000000', true];
        yield 'max denied by default' => [new Uuid(), 'ffffffff-ffff-ffff-ffff-ffffffffffff', false];
        yield 'max allowed' => [new Uuid(allowMax: true), 'FFFFFFFF-FFFF-FFFF-FFFF-FFFFFFFFFFFF', true];
        yield 'object not coerced' => [new Uuid(), new \stdClass(), false];
    }

    public function testFactoryAllowsExplicitNilAndMaxPolicy(): void
    {
        $rule = (new RuleFactory())->createRule('uuid(null,true,true)');
        self::assertTrue($rule('00000000-0000-0000-0000-000000000000'));
        self::assertTrue($rule('ffffffff-ffff-ffff-ffff-ffffffffffff'));
        self::assertFalse($rule('550e8400-e29b-91d4-a716-446655440000'));
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationsAreRejected(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Uuid(...$arguments);
    }

    public static function invalidConfigurations(): iterable
    {
        yield [[0]];
        yield [[9]];
        yield [[4, true]];
        yield [[4, false, true]];
    }

    public function testFactoryDefaultsDoNotOptIntoNilOrMaxUuid(): void
    {
        $factory = new RuleFactory();
        foreach ([
            $factory->createRule('uuid'),
            $factory->createNamed('uuid'),
            $factory->createRule('uuid(null,true)'),
            $factory->createNamed('uuid', [null, true]),
            $factory->createRule('uuid(null,false,true)'),
            $factory->createNamed('uuid', [null, false, true]),
        ] as $index => $rule) {
            $nil = $index === 2 || $index === 3;
            $max = $index === 4 || $index === 5;
            $validator = new Validator(['id' => $rule]);
            foreach ([
                ['550e8400-e29b-41d4-a716-446655440000', true],
                ['00000000-0000-0000-0000-000000000000', $nil],
                ['ffffffff-ffff-ffff-ffff-ffffffffffff', $max],
            ] as [$value, $expected]) {
                self::assertSame($expected, $rule($value));
                self::assertSame($expected, $validator->validate(['id' => $value]) === true);
            }
        }
    }
}
