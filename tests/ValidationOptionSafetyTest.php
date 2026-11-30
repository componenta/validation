<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationOptionSafetyTest extends TestCase
{
    #[DataProvider('invalidOptions')]
    public function testMalformedOptionsFailBeforeInputIsConsumed(string $key, mixed $value): void
    {
        $validator = new Validator(['name' => new Required()]);
        $data = (static function (): iterable {
            throw new \LogicException('Input must not be consumed on invalid configuration.');
            yield 'name' => 'ok';
        })();
        $this->expectException(\TypeError::class);
        $validator->validate($data, new ValidationOptions(...[$key => $value]));
    }

    public static function invalidOptions(): iterable
    {
        foreach (['stopOnFirstFailure', 'skipUnknownFields'] as $key) {
            foreach (['false', '0', 1, null, []] as $value) {
                yield [$key, $value];
            }
        }
        yield ['attributes', null];
        yield ['attributes', 'metadata'];
    }

    public function testUnknownAttributeKeysDoNotBecomeExecutionSettings(): void
    {
        $validator = new Validator(['name' => new Required()]);
        $options = new ValidationOptions(attributes: [
            'THROW_ON_FAILURE' => true,
            'VALIDATION_RULES' => ['name' => 'invalid'],
            'PROCESSED_FIELDS' => ['invented'],
        ]);
        $result = $validator->validate([], $options);
        self::assertInstanceOf(\Componenta\Validation\Error\ErrorMessageCollectorInterface::class, $result);
        self::assertCount(1, $result);
    }

    #[DataProvider('invalidLocales')]
    public function testDictionaryLoadsOnlyBundledLocales(mixed $locale): void
    {
        $this->expectException(InvalidArgumentException::class);
        Dictionary::fromDefaults(['en_US', $locale]);
    }

    public static function invalidLocales(): iterable
    {
        yield ['../src/ConfigKey'];
        yield ['../../composer'];
        yield ['en_US/../en_US'];
        yield ["en_US\0"];
        yield ['EN_US'];
        yield ['unknown'];
        yield [42];
        yield [null];
    }

    public function testCustomLocaleStillWorksWithExplicitDictionary(): void
    {
        $formatter = new MessageFormatter(new Dictionary(['custom' => ['validation.required' => 'Custom message']]));
        $validator = new Validator(['name' => new Required()], formatter: $formatter, locale: 'custom');
        $errors = $validator->validate([]);
        self::assertSame(['name' => 'Custom message'], $errors->toArray());
        self::assertSame(Dictionary::fromDefaults(['es_US'])->messages['es_US'], Dictionary::fromDefaults(['es_ES'])->messages['es_ES']);
    }
}
