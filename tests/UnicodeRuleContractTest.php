<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\Alpha;
use Componenta\Validation\Rule\AlphaDash;
use Componenta\Validation\Rule\AlphaNumeric;
use Componenta\Validation\Rule\Length;
use Componenta\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class UnicodeRuleContractTest extends TestCase
{
    public function testCodePointLengthIsIndependentOfGlobalEncoding(): void
    {
        $old = mb_internal_encoding();
        try {
            mb_internal_encoding('ISO-8859-1');
            $rule = new Length(exact: 2);
            self::assertTrue($rule('éЖ'));
            self::assertTrue((new Validator(['value' => $rule]))->validate(['value' => 'éЖ']));
            self::assertFalse($rule("\xffa"));
            $errors = (new Validator(['value' => $rule]))->validate(['value' => "\xffa"]);
            self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
            self::assertStringContainsString('UTF-8', $errors->toArray()['value']);
        } finally {
            mb_internal_encoding($old);
        }
    }

    public function testCombiningMarksOnlyFollowLettersAndAsciiRemainsStrict(): void
    {
        foreach ([Alpha::class, AlphaNumeric::class, AlphaDash::class] as $class) {
            $rule = new $class();
            self::assertTrue($rule("e\u{0301}"));
            self::assertTrue((new Validator(['value' => $rule]))->validate(['value' => "e\u{0301}"]));
            self::assertFalse($rule("\u{0301}e"));
            self::assertFalse($rule("e\n"));
            self::assertFalse($rule("\xff"));
            self::assertFalse((new $class(ascii: true))("e\u{0301}"));
        }
        self::assertFalse((new Alpha())('a1'));
        self::assertTrue((new AlphaNumeric())('a1'));
        self::assertTrue((new AlphaDash())('a1_-'));
    }
    public function testLongValidUnicodeInputsDoNotExhaustTheRegexMatchBudget(): void
    {
        $old = ini_get('pcre.backtrack_limit');
        try {
            ini_set('pcre.backtrack_limit', '128');
            foreach ([
                [new Alpha(), str_repeat("e\u{0301}", 10000)],
                [new AlphaNumeric(), str_repeat("e\u{0301}1", 10000)],
                [new AlphaDash(), str_repeat("e\u{0301}1_-", 10000)],
            ] as [$rule, $value]) {
                self::assertTrue($rule($value));
                self::assertTrue((new Validator(['value' => $rule]))->validate(['value' => $value]));
                self::assertFalse($rule($value . "!"));
            }
            self::assertFalse((new AlphaNumeric())("1\u{0301}"));
            self::assertFalse((new AlphaDash())("_\u{0301}"));
            self::assertFalse((new AlphaDash())("-\u{0301}"));
            self::assertTrue((new AlphaDash())("a\u{0301}\u{0302}_"));
        } finally {
            ini_set('pcre.backtrack_limit', $old);
        }
    }
}
