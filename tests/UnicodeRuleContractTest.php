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
}
