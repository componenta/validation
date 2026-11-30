<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Rule\NotRegex;
use Componenta\Validation\Rule\Regex;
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
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(NotRegex::INVALID_ENCODING_MESSAGE_ID, $result->items[0]->messageId);
        $factory = new RuleFactory();
        self::assertTrue((new Validator(['v' => $factory->createRule('not_regex("~^(red|blue)$~")|required')]))->validate(['v' => 'green']));
        self::assertInstanceOf(Violations::class, (new Validator(['v' => $factory->createRule('not_regex("~^(red|blue)$~")')]))->validate(['v' => 'red']));
        $limited = new NotRegex('~(*NO_JIT)(*LIMIT_MATCH=50)(*NO_START_OPT)(*NO_AUTO_POSSESS)\A(a+)+\z~');
        $this->expectException(ValidationLimitExceeded::class);
        $this->expectExceptionMessage('Validation resource limit exceeded: pcre.backtrack.');
        $limited(str_repeat('a', 64) . '!');
    }

    public function testCustomMessageIdDoesNotRetainPatternOrInput(): void
    {
        $rule = new Regex('~\Asecret-pattern\z~', 'custom.format');
        $result = $rule->validate(FieldValue::present(FieldPath::fromString('value'), 'secret-input'), new RuleContext());
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame('custom.format', $result->items[0]->messageId);
        self::assertSame([], $result->items[0]->parameters);
        self::assertSame('Check the format.', (new MessageFormatter(Dictionary::fromDefaults()->withMessages('en_US', ['custom.format' => 'Check the format.'])))->format($result->items[0], 'en_US'));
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
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSchemes')]
    public function testInvalidSchemeConfigurationIsRejected(array $schemes, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        new Url($schemes);
    }

    public static function invalidSchemes(): iterable
    {
        yield 'empty list' => [[], 'Expected a non-empty list of allowed schemes.'];
        yield 'colon in scheme' => [['https:'], 'Invalid URL scheme.'];
        yield 'empty scheme' => [[''], 'Invalid URL scheme.'];
        yield 'integer scheme' => [[42], 'Invalid URL scheme.'];
        yield 'non-list' => [['http' => 'https'], 'Expected a non-empty list of allowed schemes.'];
    }

    public function testSchemeFailureReportsNormalizedUniqueSchemesAcrossEvaluations(): void
    {
        $rule = new Url(['HTTPS', 'http', 'https', 'Custom+Scheme']);
        $context = new RuleContext();
        foreach (['url', 'rows.1.url'] as $name) {
            $path = FieldPath::fromString($name);
            $result = $rule->validate(FieldValue::present($path, 'ftp://example.com/a'), $context);
            self::assertInstanceOf(Violations::class, $result);
            self::assertSame($path, $result->items[0]->path);
            self::assertSame(Url::INVALID_PROTOCOL_MESSAGE_ID, $result->items[0]->messageId);
            self::assertSame(['protocols' => 'https, http, custom+scheme'], $result->items[0]->parameters);
        }
        self::assertTrue($rule('HTTPS://example.com/a'));
    }
}
