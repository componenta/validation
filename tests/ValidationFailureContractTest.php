<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Validation\ValidationEnforcer;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Exception\ValidationException;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\IsBoolean;
use Componenta\Validation\Rule\MimeType;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\UploadedFile;
use Componenta\Validation\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class ValidationFailureContractTest extends TestCase
{
    public function testGeneralViolationIsAReportedFailure(): void
    {
        $rule = new class implements RuleInterface {
            public string $name { get => 'reject'; }

            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                return new \Componenta\Validation\Error\Violations(new \Componenta\Validation\Error\Violation($field->path, 'validation.invalid'));
            }
        };
        $validator = new Validator(['field' => $rule]);

        $errors = $validator->validate(['field' => 'value']);

        self::assertInstanceOf(Violations::class, $errors);
        self::assertCount(1, $errors);
        self::assertSame(['field' => ['The value is invalid.']], RuleHarness::messages($errors));
    }

    public function testThrowOnFailureDoesNotRequireFormattingTheErrors(): void
    {
        $validator = new Validator(['name' => new Required()]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Validation failed');
        (new ValidationEnforcer($validator))->enforce([]);
    }

    public function testABuiltInRuleFormatsItsErrorsWithADefaultContext(): void
    {
        $rule = new Required();

        $errors = RuleHarness::validate($rule, '', 'name');

        self::assertInstanceOf(Violations::class, $errors);
        self::assertSame(['name' => ['This field is required.']], RuleHarness::messages($errors));
    }

    public function testFormatPreservesTheLiteralTextInPlaceholderValues(): void
    {
        $formatter = new MessageFormatter(new Dictionary(['en_US' => ['test.message' => ':min / :minimum']]));
        $violation = new \Componenta\Validation\Error\Violation(\Componenta\Validation\Field\FieldPath::fromString('field'), 'test.message', ['min' => ':minimum', 'minimum' => '10']);

        self::assertSame(':minimum / 10', $formatter->format($violation, 'en_US'));
    }

    #[DataProvider('bundledLocales')]
    public function testBundledDictionariesCanRenderUploadAndBooleanFailures(string $locale): void
    {
        $upload = $this->createStub(UploadedFileInterface::class);
        $upload->method('getError')->willReturn(UPLOAD_ERR_NO_FILE);
        $validator = new Validator([
            'document' => new UploadedFile(),
            'missing' => new UploadedFile(),
            'mime' => new MimeType($this->createStub(MimeTypeDetectorInterface::class), ['text/plain']),
            'flag' => new IsBoolean(),
        ]);

        $errors = $validator->validate(['document' => 'not a file', 'missing' => $upload, 'mime' => $upload, 'flag' => 'undefined']);

        self::assertInstanceOf(Violations::class, $errors);
        $messages = MessageFormatter::fromDefaults([$locale])->formatAll($errors, $locale);
        self::assertSame(['document', 'missing', 'mime', 'flag'], array_keys($messages));
        self::assertStringContainsString((string) UPLOAD_ERR_NO_FILE, $messages['missing'][0]);
        self::assertStringContainsString((string) UPLOAD_ERR_NO_FILE, $messages['mime'][0]);
    }

    public static function bundledLocales(): iterable
    {
        yield 'English' => ['en_US'];
        yield 'Russian' => ['ru_RU'];
        yield 'French' => ['fr_FR'];
        yield 'German' => ['de_DE'];
        yield 'Spanish' => ['es_US'];
    }

    public function testValidationExceptionDoesNotCopyUntrustedPathsIntoItsMessage(): void
    {
        $key = "untrusted\r\n\x1B\u{2028}\xFF";
        $validator = new Validator(['*' => new Required()]);
        try {
            (new ValidationEnforcer($validator))->enforce([$key => '']);
            self::fail('Required validation did not reject the field.');
        } catch (ValidationException $exception) {
            self::assertSame('Validation failed', $exception->getMessage());
            self::assertSame([$key], $exception->violations->items[0]->path->segments);
            self::assertSame('validation.required', $exception->violations->items[0]->messageId);
            self::assertSame('Application message', (new ValidationException($exception->violations, 'Application message'))->getMessage());
        }
    }

    public function testUnknownFieldDiagnosticsEscapeControlCharactersAndInvalidUtf8(): void
    {
        $key = "bad\r\n\x1B\x7F\u{0085}\u{2028}\xFF'";
        $validator = new Validator(['known' => new Required()]);
        try {
            $validator->validate([$key => 1], new \Componenta\Validation\ValidationOptions(skipUnknownFields: false));
            self::fail('Unknown field was silently accepted.');
        } catch (\LogicException $exception) {
            self::assertSame("No rule defined for field 'bad\\r\\n\\033\\177\\302\\205\\342\\200\\250\\377\\''", $exception->getMessage());
            self::assertDoesNotMatchRegularExpression('/[^\x20-\x7E]/', $exception->getMessage());
        }
    }
}
