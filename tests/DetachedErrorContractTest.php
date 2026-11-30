<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Formatter\MessageFormatterInterface;
use Componenta\Validation\Rule\Distinct;
use Componenta\Validation\Rule\Range;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class DetachedErrorContractTest extends TestCase
{
    public function testErrorsDoNotRetainInputHistoryOrCustomAttributes(): void
    {
        $secret = 'secret-password-test-value';
        $context = new ValidationOptions(attributes: ['private' => 'private-context-test-value']);
        $validator = new Validator([
            'name' => new Required(),
            'tokens' => new Distinct(),
            'number' => new Range(max: 5),
        ]);

        $result = $validator->validate(['name' => '', 'password' => $secret, 'tokens' => [$secret, $secret], 'number' => 923456789], $context);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['Duplicate values found.'], RuleHarness::messages($result)['tokens']);
        self::assertSame([], $result->groupByPath()['tokens'][0]->parameters);
        self::assertArrayNotHasKey('actual', $result->groupByPath()['number'][0]->parameters);

        foreach ([serialize($result), var_export(RuleHarness::messages($result), true), print_r($result, true)] as $representation) {
            self::assertStringNotContainsString($secret, $representation);
            self::assertStringNotContainsString('private-context-test-value', $representation);
            self::assertStringNotContainsString('923456789', $representation);
        }
    }

    public function testFormatterReceivesOnlyDetachedMetadataAndUsesAnImmutableDictionary(): void
    {
        $dictionary = new Dictionary(['en_US' => ['validation.required' => 'Original :attribute']]);
        $formatter = new MessageFormatter($dictionary);
        $result = (new Validator(['name' => new Required()]))->validate([]);
        self::assertInstanceOf(Violations::class, $result);

        $changed = new MessageFormatter($dictionary->withMessages('en_US', ['validation.required' => 'Changed :attribute']));
        self::assertSame(['name' => ['Original name']], $formatter->formatAll($result, 'en_US'));
        self::assertSame(['name' => ['Changed name']], $changed->formatAll($result, 'en_US'));
        self::assertSame(['name' => ['Original name']], $formatter->formatAll($result, 'en_US'));

        $violation = $result->items[0];
        self::assertSame('name', (string) $violation->path);
        self::assertSame('validation.required', $violation->messageId);
    }

    public function testValidationNeverRequiresFormattingAndRetainsNoFormatter(): void
    {
        $formatter = new class implements MessageFormatterInterface {
            public array $calls = [];
            public function format(Violation $violation, string $locale): string
            {
                $this->calls[] = [$violation, $locale];
                return $locale . ':' . $violation->path . ':' . $violation->messageId;
            }
        };
        $rule = new \Componenta\Validation\Rule\Callback(static fn ($field, $context): Violations =>
            new Violations(new Violation($field->path, 'custom.unregistered')));
        $result = (new Validator(['field' => $rule]))->validate(['field' => 'private']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([], $formatter->calls);
        self::assertSame('custom.unregistered', $result->items[0]->messageId);
        self::assertStringNotContainsString('private', serialize($result));
        self::assertSame('custom:field:custom.unregistered', $formatter->format($result->items[0], 'custom'));
        self::assertSame([[$result->items[0], 'custom']], $formatter->calls);
    }

    #[DataProvider('invalidParameterNames')]
    public function testViolationRejectsParameterNamesThatCannotBeUsedInTemplates(string|int $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Violation(FieldPath::fromString('name'), 'test.failure', [$name => 'value']);
    }

    public static function invalidParameterNames(): iterable
    {
        yield [0];
        yield [''];
        yield ['2start'];
        yield ['some-name'];
        yield ['some.name'];
        yield [':min'];
        yield ["end\n"];
        yield ['имя'];
    }

    public function testViolationRejectsObjectParametersAndDetachesScalarReferences(): void
    {
        $value = 'original';
        $violation = new Violation(FieldPath::fromString('name'), 'test.failure', ['label' => &$value]);
        $value = 'changed';
        self::assertSame(['label' => 'original'], $violation->parameters);

        $this->expectException(InvalidArgumentException::class);
        new Violation(FieldPath::fromString('name'), 'test.failure', ['object' => new \stdClass()]);
    }
}
