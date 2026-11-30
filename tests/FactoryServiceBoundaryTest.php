<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\Environment;
use Componenta\Validation\ConfigKey;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Factory\MessageFormatterFactory;
use Componenta\Validation\Factory\ValidatorFactoryFactory;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\DictionaryInterface;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFactoryInterface;
use Componenta\Validation\Walker\Target;
use Componenta\Validation\Walker\TraversalBudgetInterface;
use Componenta\Validation\Walker\WalkerInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class FactoryServiceBoundaryTest extends TestCase
{
    public function testExplicitDictionaryDoesNotRequireConfigurationService(): void
    {
        $dictionary = $this->createMock(DictionaryInterface::class);
        $dictionary->expects(self::once())->method('find')->with('custom.required', 'custom')->willReturn('Field :attribute');
        $container = $this->container([DictionaryInterface::class => $dictionary]);
        $formatter = (new MessageFormatterFactory())($container);
        self::assertSame('Field name', $formatter->format(new Violation(FieldPath::fromString('name'), 'custom.required'), 'custom'));
    }

    public function testConfiguredDictionaryAndBundledLocalesAreUsedWhenNoServiceExists(): void
    {
        $violation = new Violation(FieldPath::fromString('name'), 'validation.required');
        $config = new Config([ConfigKey::DICTIONARY => ['custom' => ['validation.required' => 'Check :attribute']]], new Environment([]));
        $formatter = (new MessageFormatterFactory())($this->container([Config::class => $config]));
        self::assertSame('Check name', $formatter->format($violation, 'custom'));

        $config = new Config([ConfigKey::USED_LOCALES => ['en_US']], new Environment([]));
        $formatter = (new MessageFormatterFactory())($this->container([Config::class => $config]));
        self::assertSame('This field is required.', $formatter->format($violation, 'en_US'));
        $this->expectException(\Componenta\Validation\Error\MessageNotFoundException::class);
        $formatter->format($violation, 'ru_RU');
    }

    #[DataProvider('invalidServices')]
    public function testInvalidOptionalServicesNeverBecomeDefaultServices(string $id, mixed $value): void
    {
        $container = $this->container([$id => $value]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($id . ' service must implement ' . $id . '.');
        match ($id) {
            DictionaryInterface::class => (new MessageFormatterFactory())($container),
            default => (new ValidatorFactoryFactory())($container),
        };
    }

    public static function invalidServices(): iterable
    {
        foreach ([DictionaryInterface::class, RuleFactoryInterface::class, WalkerInterface::class] as $id) {
            yield [$id, null];
            yield [$id, new \stdClass()];
        }
    }

    public function testValidatorFactoryUsesConfiguredRuleFactoryAndWalker(): void
    {
        $rule = new Required();
        $rules = (new RuleFactory())->withFactory('application-required', static fn () => $rule);
        $walker = $this->createMock(WalkerInterface::class);
        $walker->expects(self::once())->method('walk')->willReturnCallback(
            static function (array $data, RuleCollectorInterface $definitions, TraversalBudgetInterface $budget) use ($rule): iterable {
                self::assertSame(['value' => 'ignored by custom walker'], $data);
                self::assertSame($rule, $definitions->get('value'));
                $path = FieldPath::fromString('value');
                $budget->visit($path);
                yield new Target(FieldValue::missing($path), $rule);
            },
        );
        $factory = (new ValidatorFactoryFactory())($this->container([
            RuleFactoryInterface::class => $rules,
            WalkerInterface::class => $walker,
        ]));
        $result = $factory->createFrom(['value' => 'application-required'])->validate(['value' => 'ignored by custom walker']);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame([['value', ['value'], 'validation.required', []]], RuleHarness::metadata($result));
    }

    public function testDefaultValidatorFactoryRequiresNoOptionalServices(): void
    {
        $factory = (new ValidatorFactoryFactory())($this->container([]));
        $validator = $factory->createFrom(['value' => 'required']);
        self::assertTrue($validator->validate(['value' => 0]));
        $result = $validator->validate([]);
        self::assertInstanceOf(Violations::class, $result);
        self::assertSame('validation.required', $result->items[0]->messageId);
    }

    private function container(array $services): ContainerInterface
    {
        return new class($services) implements ContainerInterface {
            public function __construct(private array $services) {}
            public function has(string $id): bool { return array_key_exists($id, $this->services); }
            public function get(string $id): mixed
            {
                if (!$this->has($id)) {
                    throw new \LogicException('Unexpected service lookup: ' . $id);
                }
                return $this->services[$id];
            }
        };
    }
}
