<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\FinfoDetector;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\Context;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Factory\RuleFactoryFactory;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\ArrayOf;
use Componenta\Validation\Rule\Email;
use Componenta\Validation\Rule\MimeType;
use Componenta\Validation\Rule\Nullable;
use Componenta\Validation\Rule\Sometimes;
use Componenta\Validation\Rule\OneOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\Rule\Url;
use Componenta\Validation\Validator;
use Componenta\Validation\ValidatorInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;

final class RegressionTest extends TestCase
{
    public function testOneOfKeepsSearchingUnderStopOnFirstFailure(): void
    {
        $rule = new OneOf(new Email(), new Url());

        $field = \Componenta\Validation\Field\FieldValue::present(
            \Componenta\Validation\Field\FieldPath::fromString('url'),
            'https://example.com',
        );
        $context = new \Componenta\Validation\RuleContext(stopOnFirstFailure: true);
        self::assertTrue($context->evaluate($rule, $field));
    }

    public function testCompositesSupportValidateOnlyCustomRules(): void
    {
        $rule = new class implements RuleInterface {
            public string $name {
                get => 'validate_only';
            }

            public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
            {
                return $field->value === 'ok' ? true : new \Componenta\Validation\Error\Violations(new \Componenta\Validation\Error\Violation($field->path, 'validation.invalid'));
            }
        };

        self::assertTrue((new AllOf($rule))('ok'));
        self::assertTrue((new OneOf($rule))('ok'));
        self::assertTrue((new ArrayOf($rule))(['ok']));
    }

    public function testGeneratorInputIsMaterializedOnce(): void
    {
        $data = (static function (): \Generator {
            yield 'name' => 'Ada';
        })();

        self::assertTrue((new Validator(['name' => new Required()]))->validate($data));
    }

    public function testMissingNestedAndWildcardFieldsAreValidated(): void
    {
        $validator = new Validator([
            'profile.email' => new Required(),
            'items.*.sku' => new Required(),
        ]);

        $result = $validator->validate([
            'items' => [
                ['name' => 'First'],
                ['sku' => 'ok'],
            ],
        ]);

        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertArrayHasKey('profile.email', $result->toArray());
        self::assertArrayHasKey('items.0.sku', $result->toArray());
    }

    public function testStrictMissingRuleModeSkipsTraversalOnlyContainers(): void
    {
        $validator = new Validator([
            'items.*.sku' => new Required(),
        ]);

        self::assertTrue($validator->validate(
            ['items' => [['sku' => 'ok']]],
            new ValidationOptions(skipUnknownFields: false),
        ));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('overlappingMissingRules')]
    public function testMissingValuesUseTheMostSpecificRule(string $generic, string $specific, bool $required): void
    {
        $rules = [
            $generic => $required ? new Sometimes(new Required()) : new Required(),
            $specific => $required ? new Required() : new Sometimes(new Required()),
        ];

        foreach ([$rules, array_reverse($rules, true)] as $registrations) {
            $result = (new Validator($registrations))->validate(['items' => [[]]]);

            if ($required) {
                self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
                self::assertSame(['items.0.name'], array_keys($result->toArray()));
            } else {
                self::assertSame(true, $result);
            }
        }
    }

    public static function overlappingMissingRules(): iterable
    {
        yield 'exact optional field' => ['items.*.name', 'items.0.name', false];
        yield 'exact required field' => ['items.*.name', 'items.0.name', true];
        yield 'more specific optional wildcard' => ['*.*.name', 'items.*.name', false];
        yield 'more specific required wildcard' => ['*.*.name', 'items.*.name', true];
    }

    public function testProgrammaticNullableAllOfAcceptsNull(): void
    {
        self::assertTrue(RuleHarness::validate(new AllOf(new Nullable(new Email())), null, new Context()));
    }

    public function testIfThenStringAliasIsNotExposed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RuleFactory())->createRule('ifthen:required,email');
    }

    public function testRuleFactoryDependenciesRemainOptional(): void
    {
        $factory = (new RuleFactoryFactory())(new TestContainer());

        self::assertInstanceOf(Email::class, $factory->createRule('email'));
    }

    public function testMimeRuleDoesNotReadStreamAfterUploadFailure(): void
    {
        $detector = $this->createMock(MimeTypeDetectorInterface::class);
        $detector->expects(self::never())->method('detectMimeType');
        $upload = new FailingUploadedFile();

        $result = RuleHarness::validate(new MimeType($detector, ['text/plain']), $upload, new Context());

        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertFalse($upload->streamRequested);
    }

    public function testMimeRuleAcceptsNativeDetectorResultsAndRejectsNonmatchingTypes(): void
    {
        $detector = new FinfoDetector();

        foreach ([['text/plain', true], ['image/jpeg', false], ['TEXT/Plain', true]] as [$allowed, $expected]) {
            foreach ([false, true] as $useValidate) {
                $stream = $this->createStub(StreamInterface::class);
                $stream->method('isReadable')->willReturn(true);
                $stream->method('isSeekable')->willReturn(false);
                $stream->method('eof')->willReturnOnConsecutiveCalls(false, true);
                $stream->method('read')->willReturn('plain text');

                $upload = $this->createStub(UploadedFileInterface::class);
                $upload->method('getError')->willReturn(UPLOAD_ERR_OK);
                $upload->method('getStream')->willReturn($stream);

                $rule = new MimeType($detector, [$allowed]);
                if ($useValidate) {
                    $result = RuleHarness::validate($rule, $upload, new Context());
                    if ($expected) {
                        self::assertTrue($result);
                    } else {
                        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
                    }
                } else {
                    self::assertSame($expected, $rule($upload));
                }
            }
        }
    }

    public function testAttributeRulesUseTheDefaultValidator(): void
    {
        $rules = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory(new TestContainer(), $rules), $rules);
        self::assertTrue($provider->provide(AttributeRulesDto::class)?->validate(['email' => 'user@example.com']));
    }

    public function testValidatedByResolvesTheConfiguredValidator(): void
    {
        $validator = new DelegatedValidator();
        $rules = new RuleFactory();
        $provider = new AttributeValidationProvider(
            new ValidatorFactory(new TestContainer([DelegatedValidator::class => $validator]), $rules), $rules,
        );
        self::assertSame($validator, $provider->provide(DelegatedDto::class));
    }

    public function testValidatedByCannotBeCombinedWithPropertyRules(): void
    {
        $rules = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory(new TestContainer(), $rules), $rules);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot combine');
        $provider->provide(ConflictingDto::class);
    }

}

final class TestContainer implements ContainerInterface
{
    /** @param array<string, mixed> $entries */
    public function __construct(private array $entries = []) {}

    public function get(string $id): mixed
    {
        if (!$this->has($id)) {
            throw new class("Missing $id") extends \RuntimeException implements \Psr\Container\NotFoundExceptionInterface {};
        }

        return $this->entries[$id];
    }

    public function has(string $id): bool
    {
        return array_key_exists($id, $this->entries);
    }
}

final class FailingUploadedFile implements UploadedFileInterface
{
    public bool $streamRequested = false;

    public function getStream(): StreamInterface
    {
        $this->streamRequested = true;
        throw new \RuntimeException('Stream must not be requested.');
    }

    public function moveTo(string $targetPath): void {}

    public function getSize(): ?int
    {
        return null;
    }

    public function getError(): int
    {
        return UPLOAD_ERR_NO_FILE;
    }

    public function getClientFilename(): ?string
    {
        return null;
    }

    public function getClientMediaType(): ?string
    {
        return null;
    }
}

final class AttributeRulesDto
{
    #[Required]
    #[Validate('email')]
    public string $email;
}

#[ValidatedBy(DelegatedValidator::class)]
final class DelegatedDto {}

final class DelegatedValidator implements ValidatorInterface
{
    public function validate(iterable $data, ?ValidationOptions $options = null): true|ErrorMessageCollectorInterface
    {
        return true;
    }
}

#[ValidatedBy(DelegatedValidator::class)]
final class ConflictingDto
{
    #[Required]
    public string $name;
}
