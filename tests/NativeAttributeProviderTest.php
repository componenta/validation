<?php
declare(strict_types=1);
namespace Componenta\Validation\Tests;

use Attribute;
use Componenta\Validation\Attribute\Validate;
use Componenta\Validation\Attribute\Field;
use PHPUnit\Framework\Attributes\DataProvider;
use Componenta\Validation\Attribute\ValidatedBy;
use Componenta\Validation\ContextInterface;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Factory\ValidatorFactory;
use Componenta\Validation\Factory\ValidatorFactoryInterface;
use Componenta\Validation\Provider\AttributeValidationProvider;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleInterface;
use Componenta\Validation\ValidatorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class NativeAttributeProviderTest extends TestCase
{
    public function testConflictingDeclarationsAreRejectedBeforeConstructingRules(): void
    {
        $provider = new AttributeValidationProvider($this->createStub(ValidatorFactoryInterface::class), new RuleFactory());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('cannot combine #[ValidatedBy] with property validation attributes');
        $provider->provide(ConflictingValidationDto::class);
    }

    public function testExplicitFieldOverridesValidateAliasAndPropertyName(): void
    {
        $container = $this->createStub(ContainerInterface::class);
        $rules = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory($container, $rules), $rules);

        $validator = $provider->provide(NativeAliasPrecedenceDto::class);
        self::assertNotNull($validator);
        self::assertTrue($validator->validate(['explicit' => 'ok', 'alias_only' => 'ok']));
        $errors = $validator->validate(['original' => 'ok', 'ignored_alias' => 'ok']);
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertSame(['explicit', 'alias_only'], array_keys($errors->toArray()));
        self::assertNull($provider->provide(NativeNoValidationDto::class));
    }

    #[DataProvider('invalidAttributeConfigurations')]
    public function testInvalidAttributeConfigurationsCannotProducePartialValidators(string $class, string $message): void
    {
        $validators = $this->createMock(ValidatorFactoryInterface::class);
        $validators->expects(self::never())->method('create');
        $validators->expects(self::never())->method('createFrom');
        $provider = new AttributeValidationProvider($validators, new RuleFactory());
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $provider->provide($class);
    }

    public static function invalidAttributeConfigurations(): iterable
    {
        yield [NativeRepeatedValidatedByDto::class, 'declares #[ValidatedBy] more than once'];
        yield [NativeRepeatedFieldDto::class, 'declares #[Field] more than once'];
        yield [NativeDuplicateAliasDto::class, 'is declared by more than one property'];
        yield [NativeEmptyAliasDto::class, 'must not be empty'];
        yield [NativeInvalidServiceDto::class, 'must reference a class or interface implementing'];
    }

    public function testEachProvidedValidatorEvaluatesNativeAttributesOnceWithFreshArguments(): void
    {
        NativeStateRule::$constructions = 0;
        $container = new class implements ContainerInterface {
            public function get(string $id): mixed { throw new \LogicException($id); }
            public function has(string $id): bool { return false; }
        };
        $rules = new RuleFactory();
        $provider = new AttributeValidationProvider(new ValidatorFactory($container, $rules), $rules);

        $first = $provider->provide(NativeStateDto::class);
        self::assertNotNull($first);
        self::assertTrue($first->validate(['value' => 1]));
        self::assertTrue($first->validate(['value' => 2]));
        $second = $provider->provide(NativeStateDto::class);
        self::assertNotNull($second);
        self::assertTrue($second->validate(['value' => 1]));
        self::assertSame(2, NativeStateRule::$constructions);
    }
}

#[ValidatedBy(ValidatorInterface::class)]
final class ConflictingValidationDto
{
    #[Validate('unregistered-application-rule')]
    public string $value;
}
final class NativeRuleState
{
    public int $calls = 0;
}
#[Attribute(Attribute::TARGET_PROPERTY)]
final class NativeStateRule implements RuleInterface
{
    public static int $constructions = 0;
    public string $name { get => 'native-state'; }
    public function __construct(private NativeRuleState $state) { ++self::$constructions; }
    public function validate(\Componenta\Validation\Field\FieldValue $field, \Componenta\Validation\RuleContext $context): true|\Componenta\Validation\Error\Violations
    {
        if ($field->value !== ++$this->state->calls) {
            throw new \RuntimeException('Rule state leaked between provided validators.');
        }
        return true;
    }
}
final class NativeStateDto
{
    #[NativeStateRule(new NativeRuleState())]
    public int $value;
}


final class NativeAliasPrecedenceDto
{
    #[Field('explicit')]
    #[Validate('required', as: 'ignored_alias')]
    public string $original;

    #[Validate('required', as: 'alias_only')]
    public string $another;
}

final class NativeNoValidationDto
{
    #[Field('not_a_rule')]
    public string $value;
}

#[ValidatedBy(ValidatorInterface::class)]
#[ValidatedBy(ValidatorInterface::class)]
final class NativeRepeatedValidatedByDto {}

final class NativeRepeatedFieldDto
{
    #[Field('first')]
    #[Field('second')]
    #[Validate('required')]
    public string $value;
}

final class NativeDuplicateAliasDto
{
    #[Validate('required', as: 'shared')]
    public string $first;

    #[Field('shared')]
    #[Validate('required')]
    public string $second;
}

final class NativeEmptyAliasDto
{
    #[Validate('required', as: '')]
    public string $value;
}

#[ValidatedBy(\stdClass::class)]
final class NativeInvalidServiceDto {}
