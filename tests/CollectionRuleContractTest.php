<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\AllowedKeys;
use Componenta\Validation\Rule\RequiredKeys;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CollectionRuleContractTest extends TestCase
{
    public function testKeysUsePresenceAndNativeArrayKeyIdentity(): void
    {
        $required = new RequiredKeys(['name', '1']);
        self::assertTrue($required(['name' => null, 1 => false, 'other' => 'extra']));
        self::assertFalse($required(['name' => null, '01' => false]));
        self::assertFalse($required(null));
        $allowed = new AllowedKeys(['name', 1]);
        self::assertTrue($allowed(['name' => null, '1' => false]));
        self::assertTrue($allowed([]));
        self::assertFalse($allowed(['01' => null]));
        self::assertFalse($allowed(new \stdClass()));
        self::assertTrue((new AllowedKeys([]))([]));
        self::assertFalse((new AllowedKeys([]))([null]));
        $factory = new RuleFactory();
        self::assertTrue(($factory->createRule('required_keys("name",1)'))(['name' => null, 1 => 0]));
        self::assertFalse(($factory->createRule('allowed_keys("name")'))(['secret-key' => 'secret-value']));
        $errors = (new Validator(['data' => $allowed]))->validate(['data' => ['secret-key' => 'secret-value']]);
        self::assertInstanceOf(Violations::class, $errors);
        self::assertStringNotContainsString('secret-key', RuleHarness::messages($errors)['data'][0]);
    }

    public function testAllConditionalTruthTablesAndGroupCardinality(): void
    {
        $factory = new RuleFactory();
        for ($mask = 0; $mask < 8; $mask++) {
            $data = [];
            if ($mask & 1) { $data['value'] = false; }
            if ($mask & 2) { $data['a'] = 0; }
            if ($mask & 4) { $data['b'] = 'filled'; }
            $v = (bool) ($mask & 1);
            $a = (bool) ($mask & 2);
            $b = (bool) ($mask & 4);
            $count = (int) $v + (int) $a + (int) $b;
            foreach ([
                'required_with' => $v || !($a || $b),
                'required_without' => $v || ($a && $b),
                'required_with_all' => $v || !($a && $b),
                'required_without_all' => $v || ($a || $b),
                'exactly_one' => $count === 1,
                'at_least_one' => $count >= 1,
                'mutually_exclusive' => $count <= 1,
            ] as $name => $expected) {
                $validator = new Validator(['value' => $factory->createRule($name . '("a","b")')]);
                self::assertSame($expected, $validator->validate($data) === true, $name . ':' . $mask);
            }
        }
    }

    public function testRelatedFieldsBindWithinEachItem(): void
    {
        $validator = new Validator(['items.*.value' => (new RuleFactory())->createNamed('required_with_all', ['items.*.a', 'items.*.b'])]);
        $result = $validator->validate(['items' => [['a' => 0, 'b' => false], ['a' => 'ok', 'b' => ' ']]]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['items.0.value'], array_keys($result->groupByPath()));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationDoesNotSilentlySucceed(string $kind, array $arguments, string $message): void
    {
        $factory = new RuleFactory();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        match ($kind) {
            'required_keys' => new RequiredKeys($arguments),
            'allowed_keys' => new AllowedKeys($arguments),
            default => $factory->createNamed('required_with_all', $arguments),
        };
    }

    public static function invalidConfigurations(): iterable
    {
        yield 'empty required keys' => ['required_keys', [], 'At least one key is required.'];
        yield 'coercing duplicate' => ['required_keys', [1, '1'], 'Duplicate array key.'];
        yield 'boolean key' => ['allowed_keys', [true], 'Array keys must be integers or strings.'];
        yield 'empty conditions' => ['condition', [], 'Invalid number of arguments for required_with_all.'];
        yield 'duplicate condition' => ['condition', ['a', 'a'], 'Duplicate field reference.'];
        yield 'null field reference' => ['condition', ['a', null], 'Invalid argument 2 for required_with_all.'];
    }

    public function testSelfReferenceFailsAtResolutionRatherThanConstruction(): void
    {
        $rule = (new RuleFactory())->createNamed('required_with_all', ['value']);
        $validator = new Validator(['value' => $rule]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Related fields must resolve to distinct other fields.');
        $validator->validate(['value' => 'ok']);
    }
}
