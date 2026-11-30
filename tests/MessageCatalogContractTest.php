<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\MessageNotFoundException;
use Componenta\Validation\Error\MissingMessageParameterException;
use Componenta\Validation\Error\MessageFormattingExceptionInterface;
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
    public function testLoadAllIncludesEverySupportedBundledLocale(): void
    {
        $locales = ['en_US', 'fr_FR', 'de_DE', 'ru_RU', 'es_ES', 'es_US'];
        $dictionary = Dictionary::loadAll();
        self::assertSame($locales, array_keys($dictionary->messages));
        self::assertSame(Dictionary::fromDefaults($locales)->messages, $dictionary->messages);

        $formatter = new MessageFormatter($dictionary);
        $violation = new Violation(FieldPath::fromString('value'), 'validation.required');
        $spanish = $formatter->format($violation, 'es_ES');
        self::assertNotSame('', $spanish);
        self::assertSame($spanish, $formatter->format($violation, 'es_US'));
    }

    public function testBundledCatalogContainsExactlyTheDeclaredRuleMessageIds(): void
    {
        $catalog = Dictionary::loadAll()->messages;
        // Generic rejection is available to application rules.
        $ids = ['validation.invalid' => true];

        foreach (glob(dirname(__DIR__) . '/src/Rule/*.php') as $file) {
            $class = 'Componenta\\Validation\\Rule\\' . basename($file, '.php');
            if (is_subclass_of($class, RuleInterface::class)) {
                self::assertFalse(method_exists($class, 'getMessages'), $class);
            }
            // Inspect literal identifiers, including constants and inline
            // violations, without loading a second dictionary from each rule.
            foreach (token_get_all((string) file_get_contents($file)) as $token) {
                if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $value = substr($token[1], 1, -1);
                if (preg_match('/\Avalidation\.[a-z_][a-z_0-9]*(?:\.[a-z_][a-z_0-9]*)*\z/', $value) === 1) {
                    $ids[$value] = true;
                }
            }
        }

        self::assertArrayHasKey('validation.required', $ids);
        self::assertArrayHasKey('validation.filled_fields.range', $ids);
        $expected = array_keys($ids);
        sort($expected);
        foreach ($catalog as $locale => $dictionary) {
            $actual = array_keys($dictionary);
            sort($actual);
            self::assertSame($expected, $actual, $locale);
            foreach ($dictionary as $id => $template) {
                self::assertNotSame('', trim($template), $locale . ': ' . $id);
            }
        }
        self::assertSame($catalog['es_ES'], Dictionary::fromDefaults(['es_US'])->messages['es_US']);
    }

    public function testBundledDictionaryFilesDoNotSilentlyOverwriteDuplicateIdentifiers(): void
    {
        foreach (['en_US', 'ru_RU', 'de_DE', 'fr_FR', 'es_US'] as $locale) {
            $file = dirname(__DIR__) . '/dictionary/' . $locale . '.php';
            $keys = [];
            $tokens = token_get_all((string) file_get_contents($file));
            foreach ($tokens as $index => $token) {
                if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                $next = $index + 1;
                while (isset($tokens[$next]) && is_array($tokens[$next])
                    && in_array($tokens[$next][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    ++$next;
                }
                if (!isset($tokens[$next]) || !is_array($tokens[$next]) || $tokens[$next][0] !== T_DOUBLE_ARROW) {
                    continue;
                }
                $id = substr($token[1], 1, -1);
                self::assertArrayNotHasKey($id, $keys, $locale . ': ' . $id);
                $keys[$id] = true;
            }
            self::assertSame(array_keys(Dictionary::fromDefaults([$locale])->messages[$locale]), array_keys($keys), $locale);
        }
    }

    public function testAllBundledCatalogsUseTheSameMessageIdsAndPlaceholderNames(): void
    {
        $catalog = Dictionary::loadAll()->messages;
        $english = $catalog['en_US'];
        $expectedIds = array_keys($english);
        sort($expectedIds);

        $placeholders = static function (string $template): array {
            preg_match_all('/::|:([a-zA-Z_][a-zA-Z_0-9]*)/', $template, $matches, PREG_SET_ORDER);
            $names = [];
            foreach ($matches as $match) {
                if (isset($match[1])) {
                    $names[$match[1]] = true;
                }
            }
            $names = array_keys($names);
            sort($names);
            return $names;
        };

        foreach ($catalog as $locale => $messages) {
            $ids = array_keys($messages);
            sort($ids);
            self::assertSame($expectedIds, $ids, $locale);
            foreach ($english as $id => $template) {
                self::assertSame(
                    $placeholders($template),
                    $placeholders($messages[$id]),
                    $locale . ': ' . $id,
                );
            }
        }
    }

    public function testFormattingReplacesOnlyCompletePlaceholderNames(): void
    {
        $formatter = new MessageFormatter(new Dictionary([
            'en' => ['test' => ':min / :minimum / :min_2 / :min2 / :min / ::unknown / :attribute / :::min / ::::'],
        ]));
        $violation = new Violation(FieldPath::fromString('items.0.value'), 'test', [
            'min' => 3,
            'minimum' => 10,
            'min_2' => ':min',
            'min2' => 20,
        ]);

        self::assertSame(
            '3 / 10 / :min / 20 / 3 / :unknown / items.0.value / :3 / ::',
            $formatter->format($violation, 'en'),
        );
    }

    #[DataProvider('missingParameters')]
    public function testMissingParameterIsAConfigurationError(string $template, array $parameters, string $missing): void
    {
        $formatter = new MessageFormatter(new Dictionary(['custom' => ['test' => $template]]));
        $violation = new Violation(FieldPath::fromString('items.0.value'), 'test', $parameters);
        try {
            $formatter->format($violation, 'custom');
            self::fail('Missing parameter was silently accepted.');
        } catch (MissingMessageParameterException $exception) {
            self::assertInstanceOf(MessageFormattingExceptionInterface::class, $exception);
            self::assertSame('test', $exception->messageId);
            self::assertSame('custom', $exception->locale);
            self::assertSame($missing, $exception->parameter);
        }
    }

    public static function missingParameters(): iterable
    {
        yield 'missing name is not a prefix' => [':minimum', ['min' => 3], 'minimum'];
        yield 'numeric suffix' => [':min2', ['min' => 3], 'min2'];
        yield 'case-sensitive identifier' => [':Min', ['min' => 3], 'Min'];
        yield 'missing following escaped literal' => ['::ignored :missing', [], 'missing'];
        yield 'earlier substitutions do not hide missing data' => [':value :missing', ['value' => null], 'missing'];
    }

    public function testExplicitAttributeAndEmptyFieldPathFormatting(): void
    {
        $formatter = new MessageFormatter(new Dictionary(['en' => ['test' => ':attribute']]));
        $path = FieldPath::fromString('');
        self::assertSame('attribute', $formatter->format(new Violation($path, 'test'), 'en'));
        self::assertSame('Display label', $formatter->format(new Violation($path, 'test', ['attribute' => 'Display label']), 'en'));
        self::assertSame('NULL', $formatter->format(new Violation($path, 'test', ['attribute' => null]), 'en'));
    }

    public function testFormattingPreservesDistinctScalarMeanings(): void
    {
        $formatter = new MessageFormatter(new Dictionary([
            'en' => ['test' => ':yes / :no / :nil / :zero / :empty / :decimal / :text'],
        ]));
        $violation = new Violation(FieldPath::fromString('value'), 'test', [
            'yes' => true,
            'no' => false,
            'nil' => null,
            'zero' => 0,
            'empty' => '',
            'decimal' => 1.5,
            'text' => ':yes',
        ]);

        self::assertSame('true / false / NULL / 0 /  / 1.5 / :yes', $formatter->format($violation, 'en'));
    }

    public function testFormatterSnapshotsAndMergesOnlyTheSelectedLocale(): void
    {
        $template = 'original :attribute :min :minimum :value';
        $dictionary = new Dictionary([
            'en' => ['test.message' => &$template, 'keep' => 'kept'],
            'ru' => ['test.message' => 'original ru'],
        ]);
        $original = new MessageFormatter($dictionary);
        $template = 'external mutation';
        $nextDictionary = $dictionary->withMessages('en', ['test.message' => 'changed :attribute :min :minimum :value']);
        $next = new MessageFormatter($nextDictionary);
        $added = new MessageFormatter($nextDictionary->withMessages('custom', ['test.message' => 'custom :attribute']));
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
        new Dictionary($dictionary);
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

    public function testFormatterUsesDictionaryContractAndDistinguishesMissingFromEmpty(): void
    {
        $dictionary = new class implements \Componenta\Validation\Formatter\DictionaryInterface {
            public array $requests = [];
            public function find(string $messageId, string $locale): ?string
            {
                $this->requests[] = [$messageId, $locale];
                return match ($messageId) {
                    'empty' => '',
                    'template' => 'Error at :attribute',
                    default => null,
                };
            }
        };
        $formatter = new MessageFormatter($dictionary);
        $path = FieldPath::fromString('items.0.value');
        self::assertSame('', $formatter->format(new Violation($path, 'empty'), 'custom'));
        self::assertSame('Error at items.0.value', $formatter->format(new Violation($path, 'template'), 'custom'));
        try {
            $formatter->format(new Violation($path, 'missing'), 'custom');
            self::fail('An absent template was accepted.');
        } catch (MessageNotFoundException) {
            self::assertSame([['empty', 'custom'], ['template', 'custom'], ['missing', 'custom']], $dictionary->requests);
        }
    }

    public function testFormattingAResultPreservesEveryMessageAndGroupsByFirstPathAppearance(): void
    {
        $formatter = new MessageFormatter(new Dictionary([
            'en' => ['a' => 'First :attribute', 'b' => 'Second :attribute', 'c' => 'Third :attribute'],
            'ru' => ['a' => 'Первое :attribute', 'b' => 'Второе :attribute', 'c' => 'Третье :attribute'],
        ]));
        $zero = FieldPath::fromString('0');
        $other = FieldPath::fromString('items.0.a\\.b');
        $result = new \Componenta\Validation\Error\Violations(
            new Violation($zero, 'a'),
            new Violation($other, 'b'),
            new Violation($zero, 'c'),
            new Violation($zero, 'a'),
        );
        self::assertSame([
            0 => ['First 0', 'Third 0', 'First 0'],
            'items.0.a\\.b' => ['Second items.0.a\\.b'],
        ], $formatter->formatAll($result, 'en'));
        self::assertSame([
            0 => ['Первое 0', 'Третье 0', 'Первое 0'],
            'items.0.a\\.b' => ['Второе items.0.a\\.b'],
        ], $formatter->formatAll($result, 'ru'));
        self::assertSame(['a', 'b', 'c', 'a'], array_map(static fn (Violation $v) => $v->messageId, $result->items));
    }

    public function testMissingMessageAndLocaleDoNotSilentlyFallback(): void
    {
        $formatter = new MessageFormatter(new Dictionary(['en' => ['test.message' => 'ok'], 'ru' => []]));
        $path = FieldPath::fromString('value');
        foreach ([['ru', 'test.message'], ['unknown', 'test.message'], ['en', 'unknown']] as [$locale, $id]) {
            try {
                $formatter->format(new Violation($path, $id), $locale);
                self::fail('Missing dictionary entry was silently accepted.');
            } catch (MessageNotFoundException $e) {
                self::assertInstanceOf(MessageFormattingExceptionInterface::class, $e);
                self::assertSame($id, $e->messageId);
                self::assertSame($locale, $e->locale);
                self::assertSame(sprintf('Message "%s" not found for locale "%s"', $id, $locale), $e->getMessage());
            }
        }
    }

    public function testFormatterRendersNonfiniteFloatParametersWithoutWarnings(): void
    {
        $formatter = new MessageFormatter(new Dictionary(['en' => [
            'test' => ':nan / :positive / :negative / :zero / :negativeZero / :ordinary / :nil / :yes / :no',
        ]]));
        $violation = new Violation(FieldPath::fromString('value'), 'test', [
            'nan' => NAN, 'positive' => INF, 'negative' => -INF,
            'zero' => 0.0, 'negativeZero' => -0.0, 'ordinary' => 1.25,
            'nil' => null, 'yes' => true, 'no' => false,
        ]);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            $message = $formatter->format($violation, 'en');
        } finally {
            restore_error_handler();
        }
        self::assertSame('NAN / INF / -INF / 0 / -0 / 1.25 / NULL / true / false', $message);
    }
}
