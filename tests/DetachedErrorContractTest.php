<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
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
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame('Duplicate values found.', $result->toArray()['tokens']);
        self::assertSame([], $result->get('tokens')->violation->parameters);
        self::assertArrayNotHasKey('actual', $result->get('number')->violation->parameters);

        foreach ([serialize($result), var_export($result->toArray(), true), print_r($result, true)] as $representation) {
            self::assertStringNotContainsString($secret, $representation);
            self::assertStringNotContainsString('private-context-test-value', $representation);
            self::assertStringNotContainsString('923456789', $representation);
        }
    }

    public function testFormatterReceivesOnlyDetachedMetadataAndUsesAnImmutableDictionary(): void
    {
        $dictionary = new Dictionary(['en_US' => ['validation.required' => 'Original :attribute']]);
        $formatter = new MessageFormatter($dictionary);
        $result = (new Validator(['name' => new Required()], formatter: $formatter))->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);

        $changed = new MessageFormatter($dictionary->withMessages('en_US', ['validation.required' => 'Changed :attribute']));
        self::assertSame(['name' => 'Original name'], $result->toArray());
        $other = (new Validator(['name' => new Required()], formatter: $changed))->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $other);
        self::assertSame(['name' => 'Changed name'], $other->toArray());

        $violation = $result->get('name')->violation;
        self::assertSame('name', (string) $violation->path);
        self::assertSame('validation.required', $violation->messageId);
    }

    public function testConfiguredFormatterIsLazyAndReceivesNoExecutionContext(): void
    {
        $formatter = new class implements MessageFormatterInterface {
            public int $calls = 0;
            public function format(Violation $violation, string $locale): string
            {
                ++$this->calls;
                return $locale . ':' . $violation->path . ':' . $violation->messageId;
            }
        };
        $context = Context::messageFormatter($formatter)->withAttribute('secret', 'unrelated');
        $message = new ErrorMessage(new Violation(FieldPath::fromString('field'), 'example.failure'), formatter: $formatter);
        self::assertSame(0, $formatter->calls);
        self::assertSame('en_US:field:example.failure', $message->toString());
        self::assertSame('en_US:field:example.failure', $message->toString());
        self::assertSame(1, $formatter->calls);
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
