<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\History;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleCollectorInterface;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use Componenta\Validation\Walker\Target;
use Componenta\Validation\Walker\WalkerInterface;
use Componenta\Validation\Walker\TraversalBudgetInterface;
use DateTime;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuntimeBoundaryContractTest extends TestCase
{
    #[DataProvider('invalidConfiguration')]
    public function testConfigurationFailsBeforeOneShotInputIsConsumed(array $attributes): void
    {
        $data = (static function (): iterable {
            throw new LogicException('Malformed configuration consumed the input.');
            yield 'value' => 1;
        })();
        $this->expectException(InvalidArgumentException::class);
        new RuleContext($data, attributes: $attributes);
    }

    public static function invalidConfiguration(): iterable
    {
        yield 'invalid attribute name' => [[1 => 'invalid']];
        $cycle = [];
        $cycle['self'] = &$cycle;
        yield 'recursive attributes' => [['meta' => $cycle]];
    }

    public function testDerivedContextsPreserveAllSnapshotsAndShareTheBudget(): void
    {
        $clockValue = new DateTime('2030-01-01T00:00:00.123456+01:00');
        $context = new RuleContext(
            ['value' => 7],
            stopOnFirstFailure: true,
            attributes: ['marker' => 42],
            now: $clockValue,
        );
        $seed = $context->history;
        $clockValue->modify('+1 day');
        $nextHistory = $seed->withProcessed(FieldPath::fromString('value'), 'required');
        $next = $context->forHistory($nextHistory);

        self::assertNotSame($context, $next);
        self::assertSame($seed, $context->history);
        self::assertSame($nextHistory, $next->history);
        self::assertSame([], $seed->fields);
        self::assertSame(['value'], $next->history->fields);
        self::assertSame($context->budget, $next->budget);
        self::assertSame(['value' => 7], $next->data);
        self::assertSame(['marker' => 42], $next->attributes);
        self::assertTrue($next->stopOnFirstFailure);
        self::assertSame('2030-01-01T00:00:00.123456+01:00', $next->now->format('Y-m-d\\TH:i:s.uP'));
        self::assertNotSame($context->now, $next->now);
    }

    public function testRuntimeContextDoesNotExposeInputOrMetadataInDebugOutput(): void
    {
        $context = new RuleContext(['password' => 'private-input-value'], attributes: ['credential' => 'private-metadata-value']);
        $debug = print_r($context, true);
        self::assertStringContainsString('history', $debug);
        self::assertStringNotContainsString('private-input-value', $debug);
        self::assertStringNotContainsString('private-metadata-value', $debug);

        $this->expectException(LogicException::class);
        serialize($context);
    }

    public function testCustomWalkerReceivesMaterializedInputAndStopsWithoutAdvancingAfterFailure(): void
    {
        $rule = new Required();
        $walker = new class implements WalkerInterface {
            public array $observedData = [];
            public array $observedRules = [];
            public int $advances = 0;

            public function walk(array $data, RuleCollectorInterface $rules, TraversalBudgetInterface $budget): iterable
            {
                $this->observedData = $data;
                $this->observedRules = $rules->toArray();
                ++$this->advances;
                $path = FieldPath::fromString('required');
                $budget->visit($path);
                yield new Target(FieldValue::missing($path), $rules->get('required'));
                ++$this->advances;
                throw new LogicException('Walker advanced after the first failure.');
            }
        };
        $data = (static function (): iterable {
            yield 'nested' => (static function (): iterable {
                yield 'field' => 42;
            })();
        })();
        $context = new ValidationOptions(stopOnFirstFailure: true);
        $validator = new Validator(['required' => $rule], walker: $walker);
        $result = $validator->validate($data, $context);

        self::assertInstanceOf(Violations::class, $result);
        self::assertSame(['required' => ['This field is required.']], RuleHarness::messages($result));
        self::assertSame(['nested' => ['field' => 42]], $walker->observedData);
        self::assertSame(['required' => $rule], $walker->observedRules);
        self::assertSame(1, $walker->advances);
    }

    public function testEmptySchemaIsRejectedBeforeReadingClockOrInput(): void
    {
        $clock = $this->createMock(\Psr\Clock\ClockInterface::class);
        $clock->expects(self::never())->method('now');
        $input = (static function (): iterable {
            throw new LogicException('Empty schema consumed the input.');
            yield 'field' => 1;
        })();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('No validation rules provided.');
        (new Validator([], clock: $clock))->validate($input);
    }

    public function testUnknownFieldHandlingUsesTheExplicitRunOption(): void
    {
        $rule = new Required();
        $validator = new Validator(['known' => $rule]);
        $data = ['unknown' => 'present', 'known' => 'present'];
        self::assertTrue($validator->validate($data));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("No rule defined for field 'unknown'");
        $validator->validate($data, new ValidationOptions(skipUnknownFields: false));
    }
}
