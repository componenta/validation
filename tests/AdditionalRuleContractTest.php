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
            foreach (array_keys(Dictionary::loadAll()->messages) as $locale) {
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
        yield ['semver', 'semver', ['0.0.0', '1.2.3', '1.0.0-0.3.7', '1.0.0-x-y-z.--', '1.0.0-alpha.1+001', '9999999999999999999999999.1.0', '1.0.0-01a'], ['v1.2.3', '1.2', '01.2.3', '1.02.3', '1.2.03', '1.0.0-01', '1.0.0-', '1.0.0+', '1.0.0-a..b', '1.0.0+a+b', '1.0.0-ä', "1.0.0\n", 123, null]];
        yield ['ulid', 'ulid', ['01ARZ3NDEKTSV4RRFFQ69G5FAV', '01arz3ndektsv4rrffq69g5fav', str_repeat('0', 26), '7' . str_repeat('Z', 25)], ['8' . str_repeat('0', 25), str_repeat('0', 25), str_repeat('0', 27), '0' . str_repeat('I', 25), '0' . str_repeat('L', 25), '0' . str_repeat('O', 25), '0' . str_repeat('U', 25), "0" . str_repeat('0', 24) . "\n", 0, null]];
        yield ['luhn', 'luhn', ['79927398713', '059', '00', '18'], ['79927398714', '0', '', '7992 7398713', '7992739871x', '１２３', 79927398713, null]];
        yield ['isbn', 'isbn', ['0306406152', '097522980X', '9780306406157', '9791090636071'], ['0306406153', '097522980x', '9780306406158', '9790000000001', '978-0-306-40615-7', '1234567890128', '123X567890', '030640615', null, 306406152]];
        yield ['bic', 'bic', ['DEUTDEFF', 'DEUTDEFF500', 'A1B2SE2XABC'], ['DEUTDE', 'DEUTDEFF50', 'deutdeff', 'DEUT12FF', 'DEUTDE-F', 'DEUTDEFF5000', "DEUTDEFF\n", null]];
        yield ['country', 'country', ['SE', 'US', 'JP', 'RU'], ['se', 'SWE', 'ZZ', 'EU', '001', 'US ', null, 123]];
        yield ['currency', 'currency', ['SEK', 'USD', 'EUR', 'JPY'], ['sek', 'US', 'QQQ', 'EUR ', '123', null, 123]];
        yield ['language', 'language', ['en', 'sv', 'eng', 'swe'], ['EN', 'en_US', 'en-US', 'zz', 'qqq', 'en ', null, 123]];
        yield ['locale', 'locale', ['en', 'en_US', 'en-US', 'sv_SE', 'zh_Hans_CN', 'zh-Hans-CN'], ['en_us', 'en-us', 'en_XX', 'zz_ZZ', 'zh-Hans_CN', 'en_US.UTF-8', 'en_US@calendar=gregorian', '', null, 123]];
        yield ['iban', 'iban', ['DE89370400440532013000', 'GB29NWBK60161331926819', 'FR1420041010050500013M02606'], ['DE88370400440532013000', 'DE00370400440532013000', 'DE99370400440532013000', 'DE8937040044053201300', 'ZZ89370400440532013000', 'DE89 3704 0044 0532 0130 00', 'de89370400440532013000', "DE89370400440532013000\n", 'IBANDE89370400440532013000', 'DE89-370400440532013000', str_repeat('0', 35), null, 123]];
        yield ['literal("001")', 'literal', ['001'], [1, '1', 1.0, true, '01', null]];
    }

    public function testSemanticVersionIdentifiersAreScannedWithoutSplittingTheInput(): void
    {
        $rule = (new RuleFactory())->createRule('semver');
        $validator = new Validator(['version' => $rule]);
        $separators = str_repeat('.', 2000000);
        foreach ([$separators, '1.2.3-' . $separators, '1.2.3+' . $separators] as $value) {
            self::assertFalse($rule($value));
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $validator->validate(['version' => $value]));
        }

        $prefix = str_repeat('a.', 10000);
        foreach (['1.2.3-' . $prefix . 'a', '1.2.3+' . $prefix . '01'] as $value) {
            self::assertTrue($rule($value));
            self::assertTrue($validator->validate(['version' => $value]));
        }
        foreach (['1.2.3-' . $prefix, '1.2.3-' . $prefix . '01', '1.2.3+' . $prefix . 'a+b'] as $value) {
            self::assertFalse($rule($value));
        }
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
