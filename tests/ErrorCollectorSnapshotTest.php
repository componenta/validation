<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Error\ErrorMessage;
use Componenta\Validation\Error\ErrorMessageCollector;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Error\ErrorMessageInterface;
use Componenta\Validation\Error\ErrorMessageLists;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Formatter\MessageFormatter;
use Componenta\Validation\Rule\AllOf;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use Componenta\Validation\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Traversable;

final class ErrorCollectorSnapshotTest extends TestCase
{
    private function message(string $label): ErrorMessage
    {
        return new ErrorMessage(new Violation(FieldPath::fromString('value'), 'test'), formatter: new MessageFormatter(['en_US' => ['test' => $label]]));
    }

    public function testNestedCollectorInsertionDetachesEveryLevel(): void
    {
        $leaf = new ErrorMessageCollector();
        $leaf->add(0, $this->message('first'));
        $source = new ErrorMessageCollector();
        $source->add('inner', $leaf);
        $result = new ErrorMessageCollector();
        $result->add('root', $source);

        $leaf->add(1, $this->message('second'));
        $source->get('inner')->add(1, $this->message('third'));
        self::assertSame(['root' => ['inner' => ['first']]], $result->toArray());
        self::assertCount(1, $result);
    }

    public function testAppendingMessageDoesNotCollideWithSparseNumericKeys(): void
    {
        $source = new ErrorMessageCollector();
        $source->add(1, $this->message('first'));
        $result = new ErrorMessageCollector();
        $result->add('field', $source);
        $previous = $result->get('field');
        $result->add('field', $this->message('second'));

        self::assertSame([1 => 'first', 2 => 'second'], $result->get('field')->toArray());
        self::assertSame([1 => 'first'], $previous->toArray());
    }

    public function testRecursiveCustomCollectorIsRejectedAtomically(): void
    {
        $foreign = new class($this->message('first')) implements ErrorMessageCollectorInterface {
            public iterable $messages { get => $this->getIterator(); }
            public function __construct(private ErrorMessageInterface $message) {}
            public function getIterator(): Traversable {
                yield 'first' => $this->message;
                yield 'cycle' => $this;
            }
            public function count(): int { throw new \LogicException('Do not trust recursive count.'); }
            public function has(string|int $key): bool { return true; }
            public function get(string|int $key): ErrorMessageInterface|ErrorMessageCollectorInterface { return $this; }
            public function toArray(): array { throw new \LogicException('Do not format.'); }
        };
        try {
            ErrorMessageLists::from($foreign);
            self::fail('Recursive projection accepted.');
        } catch (InvalidArgumentException $e) {
            self::assertSame('An error collector cannot contain recursive collections.', $e->getMessage());
        }
        $result = new ErrorMessageCollector();
        $result->add('original', $this->message('original'));
        foreach ([fn () => $result->add('x', $foreign), fn () => $result->merge($foreign), fn () => $result->add('self', $result)] as $operation) {
            try {
                $operation();
                self::fail('Recursive collector accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame(['original' => 'original'], $result->toArray());
            }
        }
    }

    public function testValidatorGroupsRepeatedPathsWithoutLosingOrderOrMessages(): void
    {
        $rule = new class implements RuleInterface {
            public string $name { get => 'custom'; }
            public function validate(FieldValue $field, RuleContext $context): true|RuleFailure {
                return new RuleFailure(
                    new Violation(FieldPath::fromString('0'), 'first'),
                    new Violation(FieldPath::fromString('other'), 'second'),
                    new Violation(FieldPath::fromString('0'), 'third'),
                );
            }
        };
        $formatter = new MessageFormatter(['en_US' => ['first' => 'First', 'second' => 'Second', 'third' => 'Third']]);
        $validator = new Validator(['field' => $rule], formatter: $formatter);
        $result = $validator->validate(['field' => 'bad']);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame([0 => ['First', 'Third'], 'other' => 'Second'], $result->toArray());
        self::assertCount(3, $result);
        self::assertSame([0 => ['First', 'Third'], 'other' => ['Second']], ErrorMessageLists::from($result));

        $large = new Validator(['field' => new AllOf(...array_fill(0, 1000, new Required()))]);
        $errors = $large->validate([]);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertCount(1000, $errors);
        self::assertSame(array_fill(0, 1000, 'This field is required.'), $errors->get('field')->toArray());
    }
}
