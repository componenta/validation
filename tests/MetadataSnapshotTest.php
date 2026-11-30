<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class MetadataSnapshotTest extends TestCase
{
    public function testNestedArrayReferencesCannotChangeContextSnapshots(): void
    {
        $token = 'initial';
        $object = new \stdClass();
        $generator = (static function (): iterable {
            throw new LogicException('Metadata iterable must not be consumed.');
            yield 1;
        })();
        $metadata = ['nested' => ['token' => &$token], 'object' => $object, 'generator' => $generator];
        $options = new ValidationOptions(attributes: ['metadata' => $metadata]);
        $standalone = new RuleContext(attributes: $metadata);
        $token = 'changed';

        self::assertSame('initial', $options->attributes['metadata']['nested']['token']);
        self::assertSame('initial', $standalone->attributes['nested']['token']);
        self::assertSame($object, $standalone->attributes['object']);
        self::assertSame($generator, $standalone->attributes['generator']);

        $observer = new class implements RuleInterface {
            public string $name { get => 'observe'; }
            public ?RuleContext $snapshot = null;
            public function validate(FieldValue $field, RuleContext $context): true|Violations {
                $this->snapshot = $context;
                return true;
            }
        };
        self::assertTrue((new Validator(['value' => $observer]))->validate(['value' => 1], $options));
        self::assertSame('initial', $observer->snapshot->attributes['metadata']['nested']['token']);
        self::assertSame($object, $observer->snapshot->attributes['metadata']['object']);
        self::assertSame($generator, $observer->snapshot->attributes['metadata']['generator']);
    }

    public function testRecursiveMetadataIsRejected(): void
    {
        $recursive = [];
        $recursive['self'] = &$recursive;
        $this->expectException(InvalidArgumentException::class);
        new ValidationOptions(attributes: ['recursive' => $recursive]);
    }

    public function testRuntimeContextCannotBeReinitializedOrConsumeNewInput(): void
    {
        $context = new RuleContext(data: ['value' => 1]);
        $data = (static function (): iterable {
            throw new \RuntimeException('Must not consume input.');
            yield 1;
        })();
        try {
            $context->__construct($data);
            self::fail('Context reinitialized.');
        } catch (LogicException $exception) {
            self::assertSame('Rule context is already initialized.', $exception->getMessage());
            self::assertSame(['value' => 1], $context->data);
        }
    }

    public function testDebugOutputDoesNotPrintMetadataValues(): void
    {
        $context = new ValidationOptions(attributes: ['meta' => ['password' => 'hidden-debug-test-value']]);
        self::assertStringNotContainsString('hidden-debug-test-value', print_r($context, true));
    }
}
