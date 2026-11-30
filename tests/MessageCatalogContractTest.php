<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Formatter\Dictionary;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\RuleInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessageCatalogContractTest extends TestCase
{
    public function testEveryPublishedRuleMessageIsAvailableInEveryBundledLocale(): void
    {
        $catalog = Dictionary::loadAll();
        $messages = [];
        foreach (glob(dirname(__DIR__) . '/src/Rule/*.php') as $file) {
            $class = 'Componenta\\Validation\\Rule\\' . basename($file, '.php');
            if (!is_subclass_of($class, RuleInterface::class) || !method_exists($class, 'getMessages')) {
                continue;
            }
            foreach ($class::getMessages() as $id => $template) {
                self::assertIsString($id);
                self::assertNotSame('', $id);
                self::assertIsString($template);
                self::assertNotSame('', trim($template), $class . ': ' . $id);
                $messages[$id] = true;
            }
        }

        // Conditional aliases deliberately have no separate PHP classes.
        foreach (['required_if', 'required_unless', 'required_with', 'required_with_all',
            'required_without', 'required_without_all', 'prohibited_if', 'prohibited_unless'] as $name) {
            $messages['validation.' . $name] = true;
        }

        self::assertArrayHasKey('validation.required', $messages);
        self::assertArrayHasKey('validation.filled_fields.range', $messages);
        foreach ($catalog as $locale => $dictionary) {
            foreach (array_keys($messages) as $id) {
                self::assertArrayHasKey($id, $dictionary, $locale . ': ' . $id);
                self::assertNotSame('', trim($dictionary[$id]), $locale . ': ' . $id);
            }
        }
        self::assertSame($catalog['es_ES'], Dictionary::load(['es_US'])['es_US']);
    }

    public function testFormatterSnapshotsAndMergesOnlyTheSelectedLocale(): void
    {
        $template = 'original :attribute :min :minimum :value';
        $original = new MessageFormatter([
            'en' => ['test.message' => &$template, 'keep' => 'kept'],
            'ru' => ['test.message' => 'original ru'],
        ]);
        $template = 'external mutation';
        $next = $original->withMessage('en', 'test.message', 'changed :attribute :min :minimum :value');
        $added = $next->withMessages('custom', ['test.message' => 'custom :attribute']);
        $violation = new Violation(FieldPath::fromString('items.0.value'), 'test.message', [
            'min' => ':minimum', 'minimum' => 10, 'value' => null,
        ]);

        self::assertSame('original items.0.value :minimum 10 NULL', $original->format($violation, 'en'));
        self::assertSame('changed items.0.value :minimum 10 NULL', $next->format($violation, 'en'));
        self::assertSame('changed items.0.value :minimum 10 NULL', $added->format($violation, 'en'));
        self::assertSame('original ru', $added->format($violation, 'ru'));
        self::assertSame('custom items.0.value', $added->format($violation, 'custom'));
        self::assertSame('kept', $added->format(new Violation($violation->path, 'keep'), 'en'));
        $this->expectException(MessageNotFoundException::class);
        $next->format($violation, 'custom');
    }

    #[DataProvider('invalidDictionaries')]
    public function testMalformedDictionaryIsRejected(array $dictionary): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MessageFormatter($dictionary);
    }

    public static function invalidDictionaries(): iterable
    {
        yield 'integer locale' => [[1 => ['test.message' => 'message']]];
        yield 'empty locale' => [['' => ['test.message' => 'message']]];
        yield 'nonarray locale' => [['en' => 'message']];
        yield 'integer message ID' => [['en' => [1 => 'message']]];
        yield 'empty message ID' => [['en' => ['' => 'message']]];
        yield 'nonstring template' => [['en' => ['test.message' => 42]]];
    }

    public function testMissingMessageAndLocaleDoNotSilentlyFallback(): void
    {
        $formatter = new MessageFormatter(['en' => ['test.message' => 'ok'], 'ru' => []]);
        $path = FieldPath::fromString('value');
        foreach ([['ru', 'test.message'], ['unknown', 'test.message'], ['en', 'unknown']] as [$locale, $id]) {
            try {
                $formatter->format(new Violation($path, $id), $locale);
                self::fail('Missing dictionary entry was silently accepted.');
            } catch (MessageNotFoundException $e) {
                self::assertSame(sprintf('Message "%s" not found for locale "%s"', $id, $locale), $e->getMessage());
            }
        }
    }
}
