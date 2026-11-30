<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\MimeType;
use Componenta\Validation\Rule\Regex;
use Componenta\Validation\Rule\RuleFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Componenta\Validation\Exception\ValidationLimitExceeded;

final class RuleConfigurationSecurityTest extends TestCase
{
    #[DataProvider('invalidDefinitions')]
    public function testMalformedConfigurationDoesNotSilentlyDropAConstraint(string $definition): void
    {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects(self::never())->method('detectMimeType');

        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory(detector: $detector))->createRule($definition);
    }

    public static function invalidDefinitions(): iterable
    {
        yield 'absent pattern' => ['regex'];
        yield 'empty pattern' => ['regex:'];
        yield 'invalid pattern' => ['regex:/[/'];
        yield 'file extension instead of type' => ['file:10MB,png'];
        yield 'partially valid list' => ['file:10MB,image/png,jpg'];
        yield 'empty MIME entry' => ['file:10MB,image/png,'];
        yield 'invalid MIME syntax' => ['mime_type:image/'];
        yield 'wildcard type' => ['mime_type:*/png'];
        yield 'wildcard subtype' => ['mime_type:image/*'];
        yield 'parameterized MIME' => ['mime_type:text/plain;charset=UTF-8'];
    }

    public function testDirectRegexAndMimeConfigurationAreValidated(): void
    {
        try {
            new Regex('/[/');
            self::fail('Invalid pattern accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue((new Regex('/\A[A-Z]+\z/'))('ABC'));
        }

        $this->expectException(InvalidArgumentException::class);
        new MimeType($this->createStub(MimeTypeDetectorInterface::class), []);
    }

    public function testInvalidRegexConfigurationDoesNotDependOnTheApplicationErrorHandler(): void
    {
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            foreach (['/[/','', '/unterminated'] as $pattern) {
                try {
                    new Regex($pattern);
                    self::fail('Malformed pattern accepted.');
                } catch (InvalidArgumentException $e) {
                    self::assertSame('Invalid regular expression.', $e->getMessage());
                }
            }

            $rule = new Regex('/\\A[a-z]+\\z/');
            self::assertTrue($rule('abc'));
            self::assertFalse($rule('123'));
            try {
                trigger_error('original handler sentinel', E_USER_WARNING);
                self::fail('Application error handler was not restored.');
            } catch (\ErrorException $e) {
                self::assertSame('original handler sentinel', $e->getMessage());
            }
        } finally {
            restore_error_handler();
        }
    }

    public function testMediaTypeRestrictedNamePunctuationIsNotCorrupted(): void
    {
        $detector = $this->createStub(MimeTypeDetectorInterface::class);
        foreach (['application/vnd.example+json', 'application/x_test', 'application/x$test', 'application/x&test'] as $type) {
            self::assertInstanceOf(MimeType::class, new MimeType($detector, [$type]));
        }
        $this->expectException(InvalidArgumentException::class);
        new MimeType($detector, ["application/x\nbad"]);
    }

    public function testRegexDistinguishesMismatchInvalidUtf8AndEngineFailure(): void
    {
        $rule = new Regex('/\A[a-z]+\z/u');
        self::assertTrue($rule('ok'));
        self::assertFalse($rule('123'));
        self::assertFalse($rule("\xff"));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, RuleHarness::validate($rule, "\xff", new Context()));

        // PCRE's per-pattern limit is deterministic and does not modify global INI state.
        $limited = new Regex('~(*NO_JIT)(*LIMIT_MATCH=50)(*NO_START_OPT)(*NO_AUTO_POSSESS)\A(a+)+\z~');
        $this->expectException(ValidationLimitExceeded::class);
        $this->expectExceptionMessage('Validation resource limit exceeded: pcre.backtrack.');
        RuleHarness::validate($limited, str_repeat('a', 64) . '!', new Context());
    }
}
