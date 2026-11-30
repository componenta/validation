<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Conditions;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\Filled;
use Componenta\Validation\Rule\FilledFields;
use Componenta\Validation\Rule\Prohibited;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValuePresenceContractTest extends TestCase
{
    #[DataProvider('values')]
    public function testPresenceRulesAndConditionsShareTheSameMeaning(mixed $value, bool $filled): void
    {
        $path = FieldPath::fromString('current');
        $field = FieldValue::present($path, $value);
        $context = new RuleContext(['other' => $value]);
        foreach ([new Required(), new Filled()] as $rule) {
            self::assertSame($filled, $rule($value));
            self::assertSame($filled, $rule->validate($field, $context) === true);
        }
        $prohibited = new Prohibited();
        self::assertSame(!$filled, $prohibited($value));
        self::assertSame(!$filled, $prohibited->validate($field, $context) === true);
        self::assertSame($filled, (Conditions::anyFilled('other'))($field, $context));
        self::assertSame($filled, (Conditions::allFilled('other'))($field, $context));
        self::assertTrue((new FilledFields('other', min: $filled ? 2 : 0, max: $filled ? 2 : 0))->validate($field, $context));
    }

    public static function values(): iterable
    {
        yield 'null' => [null, false];
        yield 'empty array' => [[], false];
        yield 'empty string' => ['', false];
        yield 'ASCII whitespace and NUL' => [" \t\n\r\v\f\0", false];
        foreach ([0x85, 0xA0, 0x1680, ...range(0x2000, 0x200A), 0x2028, 0x2029, 0x202F, 0x205F, 0x3000] as $code) {
            yield 'U+' . dechex($code) => [mb_chr($code, 'UTF-8'), false];
        }
        yield 'mixed whitespace' => [" \u{00A0}\0\u{2003}\f\u{2029}\t", false];
        yield 'long Unicode whitespace' => [str_repeat("\u{2003}", 10000), false];
        yield 'false' => [false, true];
        yield 'zero' => [0, true];
        yield 'string zero' => ['0', true];
        yield 'nonempty array' => [[null], true];
        yield 'ASCII text' => ["\tX\u{00A0}", true];
        yield 'Unicode text' => [" \u{00A0}中\u{2003}", true];
        yield 'zero width space' => ["\u{200B}", true];
        yield 'BOM' => ["\u{FEFF}", true];
        yield 'invalid UTF-8' => ["\xC2", true];
        yield 'truncated U+1680 prefix' => ["\xE1", true];
        yield 'truncated U+2000 prefix' => ["\xE2", true];
        yield 'truncated U+3000 prefix' => ["\xE3", true];
        yield 'non-whitespace three-byte sequence' => ["\u{200E}", true];
        yield 'truncated after whitespace' => [" \u{2003}\xE3", true];
        yield 'invalid UTF-8 after whitespace' => [" \u{00A0}\xFF", true];
        yield 'non-whitespace ASCII control' => ["\x01", true];
    }

    public function testMissingValueRemainsDifferentFromPresentEmptyValue(): void
    {
        $field = FieldValue::missing(FieldPath::fromString('value'));
        $context = new RuleContext();
        self::assertNotSame(true, (new Required())->validate($field, $context));
        self::assertTrue((new Filled())->validate($field, $context));
        self::assertTrue((new Prohibited())->validate($field, $context));
    }

    public function testPresenceDoesNotDependOnGlobalPcreLimits(): void
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        $rule = new Required();
        try {
            ini_set('pcre.backtrack_limit', '0');
            ini_set('pcre.jit', '0');
            $observed = [$rule("\u{00A0}\u{2003}"), $rule("\u{00A0}x"), $rule("\xE2\x80")];
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
            ini_set('pcre.jit', (string) $jit);
        }
        self::assertSame([false, true, true], $observed);
    }
}
