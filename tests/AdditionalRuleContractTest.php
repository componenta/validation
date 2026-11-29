<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AdditionalRuleContractTest extends TestCase
{
    #[DataProvider('cases')]
    public function testDeclarativePredicatesAndFailuresAgree(string $definition, string $name, array $valid, array $invalid): void
    {
        $rule = (new RuleFactory())->createRule($definition);
        self::assertSame($name, $rule->name);
        $context = new RuleContext();
        $path = FieldPath::fromString('input');
        $formatter = new MessageFormatter(Dictionary::loadAll());
        foreach ($valid as $value) {
            self::assertTrue($rule($value));
            self::assertTrue($rule->validate(FieldValue::present($path, $value), $context));
        }
        foreach ($invalid as $value) {
            self::assertFalse($rule($value));
            $result = $rule->validate(FieldValue::present($path, $value), $context);
            self::assertInstanceOf(RuleFailure::class, $result);
            self::assertCount(1, $result->violations);
            $violation = $result->violations[0];
            self::assertSame('input', (string) $violation->path);
            self::assertSame('validation.' . $name, $violation->messageId);
            self::assertSame([], $violation->parameters);
            foreach (array_keys(Dictionary::loadAll()) as $locale) {
                self::assertNotSame('', $formatter->format($violation, $locale));
            }
        }
    }

    public static function cases(): iterable
    {
        yield ['starts_with("ab","xy")', 'starts_with', ['abc', 'xyz', 'ab'], ['', 'a', 'zab', 'AB', 123, null]];
        yield ['ends_with("ab","xy")', 'ends_with', ['cab', 'zxy', 'ab'], ['', 'a', 'abc', 'AB', 123, null]];
        yield ['contains("a,b|c","xyz")', 'contains', ['a,b|c', 'xxxyzxx'], ['', 'abc', 'XYZ', 123, null]];
        yield ['ascii', 'ascii', ['', "\0", "\x7f", 'ASCII 123'], ['é', "\x80", "\xff", 1, null]];
        yield ['lowercase', 'lowercase', ['', 'éж', '123', 'a!'], ['Éж', 'A', "\xff", 1, null]];
        yield ['uppercase', 'uppercase', ['', 'ÉЖ', '123', 'A!'], ['éЖ', 'a', "\xff", 1, null]];
        $long = str_repeat('a', 63);
        $max = $long . '.' . $long . '.' . $long . '.' . str_repeat('a', 61);
        yield ['hostname', 'hostname', ['localhost', 'a', '3example.org', 'xn--bcher-kva.example', 'example.org.', $max, $max . '.'], ['', '.', 'a..b', '-a', 'a-', 'a_b', '127.0.0.1', '999.999.999.999', '123', 'example.123', 'bücher.de', str_repeat('a', 64), $max . 'a', "example.org\n", null]];
        yield ['mac_address', 'mac_address', ['00:11:22:AA:bb:ff', '00-11-22-AA-bb-ff', '0011.22aa.bbff'], ['00:11-22:aa:bb:ff', '0:11:22:aa:bb:ff', '00:11:22:aa:bb', '00:11:22:aa:bb:gg', '001122aabbff', 1122, null]];
        yield ['hex_color', 'hex_color', ['#abc', '#abcd', '#00ff00', '#AABBCCDD'], ['abc', '#ab', '#abcde', '#abcdefg', '#abcdz', '#aabbccdde', "#abc\n", null]];
        yield ['declined', 'declined', [false, 0, '0', 'false', 'OFF', 'No'], [true, 1, '1', 'yes', ' false', 0.0, '', null]];
        yield ['prohibited', 'prohibited', [null, '', ' ', []], [false, 0, '0', [null], 'x']];
        yield ['literal("001")', 'literal', ['001'], [1, '1', 1.0, true, '01', null]];
    }

    public function testLiteralNullDoesNotAcceptAbsence(): void
    {
        $validator = new Validator(['value' => (new RuleFactory())->createRule('literal(null)')]);
        self::assertTrue($validator->validate(['value' => null]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate([]));
    }

    public function testUnlessRulesDistinguishAbsentReferenceFromExplicitNull(): void
    {
        $factory = new RuleFactory();
        $required = new Validator(['value' => $factory->createRule('required_unless("state",null)')]);
        $prohibited = new Validator(['value' => $factory->createRule('prohibited_unless("state",null)')]);
        self::assertTrue($required->validate(['state' => null]));
        self::assertTrue($prohibited->validate(['state' => null, 'value' => 0]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $required->validate([]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $required->validate(['state' => false, 'value' => ' ']));
        self::assertTrue($required->validate(['value' => false]));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $prohibited->validate(['value' => false]));
        self::assertTrue($prohibited->validate(['state' => false, 'value' => ' ']));

        $validator = new Validator(['items.*.value' => $factory->createRule('required_unless("items.*.state","ready")')]);
        $result = $validator->validate(['items' => [['state' => 'ready'], ['state' => 'draft'], ['state' => 'draft', 'value' => 0]]]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame(['items.1.value'], array_keys($result->toArray()));
        self::assertSame('validation.required_unless', $result->get('items.1.value')->messageId);
    }

    public function testInvalidLiteralAndStringConfigurationsAreRejected(): void
    {
        foreach (['starts_with("")', 'ends_with()', 'contains(1)', 'ascii(true)', 'literal()', 'literal(required)', 'required_unless("state")', 'prohibited_unless("state",null,true)'] as $definition) {
            try {
                (new RuleFactory())->createRule($definition);
                self::fail('Accepted invalid definition: ' . $definition);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
