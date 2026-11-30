<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Rule\NotRegex;
use Componenta\Validation\Rule\Regex;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\Url;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Componenta\Validation\Exception\ValidationLimitExceeded;

final class RegexUrlContractTest extends TestCase
{
    public function testNegationRejectsInvalidUtf8AndPreservesExecutionErrors(): void
    {
        $rule = new NotRegex('/\A[a-z]+\z/u');
        self::assertFalse($rule('abc'));
        self::assertTrue($rule('123'));
        self::assertFalse($rule("\xff"));
        self::assertFalse($rule(null));
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('value'), "\xff"), new RuleContext());
        self::assertInstanceOf(RuleFailure::class, $result);
        self::assertSame(NotRegex::INVALID_ENCODING_MESSAGE_ID, $result->violations[0]->messageId);
        $factory = new RuleFactory();
        self::assertTrue((new Validator(['v' => $factory->createRule('not_regex:~^(red|blue)$~|required')]))->validate(['v' => 'green']));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, (new Validator(['v' => $factory->createRule('not_regex("~^(red|blue)$~")')]))->validate(['v' => 'red']));
        $limited = new NotRegex('~(*NO_JIT)(*LIMIT_MATCH=50)(*NO_START_OPT)(*NO_AUTO_POSSESS)\A(a+)+\z~');
        $this->expectException(ValidationLimitExceeded::class);
        $this->expectExceptionMessage('Validation resource limit exceeded: pcre.backtrack.');
        $limited(str_repeat('a', 64) . '!');
    }

    public function testCustomMessageIdDoesNotRetainPatternOrInput(): void
    {
        $rule = new Regex('~\Asecret-pattern\z~', 'custom.format');
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('value'), 'secret-input'), new RuleContext());
        self::assertInstanceOf(RuleFailure::class, $result);
        self::assertSame('custom.format', $result->violations[0]->messageId);
        self::assertSame([], $result->violations[0]->parameters);
        self::assertSame('Check the format.', (new MessageFormatter(Dictionary::fromDefaults()->withMessages('en_US', ['custom.format' => 'Check the format.'])))->format($result->violations[0], 'en_US'));
    }

    public function testUrlSchemePolicyIsExplicit(): void
    {
        $rule = new Url();
        self::assertTrue($rule('https://example.com/path'));
        self::assertTrue($rule('HTTP://example.com'));
        self::assertFalse($rule('ftp://example.com/a'));
        self::assertFalse($rule('file:///etc/passwd'));
        self::assertFalse($rule('https://example.com' . "\n"));
        self::assertTrue((new Url(['FTP']))('ftp://example.com/a'));
        self::assertTrue((new Url(null))('ftp://example.com/a'));
        foreach ([[], ['https:'], [''], [42], ['http' => 'https']] as $invalid) {
            try {
                new Url($invalid);
                self::fail('Invalid schemes accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
