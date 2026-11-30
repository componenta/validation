<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Attribute;
use Componenta\Validation\Attribute\RuleAttribute;
use Componenta\Validation\ValidationOptions;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Error\Violation;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Rule\Required;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Error\Violations;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class AttributeOrderContractTest extends TestCase
{
    public function testMixedAttributeKindsExecuteInSourceOrder(): void
    {
        $events = [];
        $factory = new RuleFactory();
        $factory->register('record', static function (array $arguments) use (&$events): RuleInterface {
            return new class($arguments[0], $events) implements RuleInterface {
                public string $name { get => $this->label; }
                private array $events;
                public function __construct(private string $label, array &$events) {
                    $this->events = &$events;
                }
                public function validate(FieldValue $field, RuleContext $context): true|Violations {
                    $this->events[] = $this->label;
                    return new Violations(new Violation($field->path, 'validation.required'));
                }
            };
        });
        $container = $this->createStub(ContainerInterface::class);
        $provider = new AttributeValidationProvider(new ValidatorFactory($container, $factory), $factory);
        $validator = $provider->provide(MixedAttributeOrderDto::class);
        self::assertNotNull($validator);

        $result = $validator->validate(['value' => '']);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame(['dependency', 'definition'], $events);
        self::assertCount(3, $result);

        $events = [];
        $result = $validator->validate(['value' => ''], new ValidationOptions(stopOnFirstFailure: true));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $result);
        self::assertSame(['dependency'], $events);
        self::assertCount(1, $result);
    }

    public function testAttributeThatIsAlsoARuleExecutesOnlyOnce(): void
    {
        DualRoleAttribute::$calls = 0;
        $factory = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory($this->createStub(ContainerInterface::class), $factory), $factory);
        $validator = $provider->provide(DualRoleDto::class);
        self::assertNotNull($validator);
        self::assertTrue($validator->validate(['value' => 'ok']));
        self::assertSame(1, DualRoleAttribute::$calls);
    }
}

#[Attribute(Attribute::TARGET_PROPERTY)]
final class RecordedAttribute extends RuleAttribute
{
    public function __construct() { parent::__construct('record'); }
    protected function getParams(): array { return ['dependency']; }
}

final class MixedAttributeOrderDto
{
    #[RecordedAttribute]
    #[Required]
    #[Validate('record("definition")')]
    public string $value;
}

#[Attribute(Attribute::TARGET_PROPERTY)]
final class DualRoleAttribute extends RuleAttribute implements RuleInterface
{
    public static int $calls = 0;
    public string $name { get => 'dual-role'; }
    public function __construct() { parent::__construct('unregistered'); }
    public function validate(FieldValue $field, RuleContext $context): true|Violations {
        ++self::$calls;
        return true;
    }
}

final class DualRoleDto
{
    #[DualRoleAttribute]
    public string $value;
}
