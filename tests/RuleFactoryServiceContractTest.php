<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Config\Config;
use Componenta\Config\ContainerValue;
use Componenta\Config\Environment;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Factory\RuleFactoryFactory;
use Componenta\Validation\Rule\RuleFactory;
use Cycle\Database\DatabaseInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class RuleFactoryServiceContractTest extends TestCase
{
    public function testAbsentServicesRemainOptionalAndAreNotFetched(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(false);
        $container->expects(self::never())->method('get');

        $factory = (new RuleFactoryFactory())(new ContainerValue($container, new Config([], new Environment([]))));
        self::assertInstanceOf(RuleFactory::class, $factory);
        self::assertTrue($factory->has('required'));
        self::assertFalse($factory->has('mime_type'));
        self::assertFalse($factory->has('password'));
    }

    #[DataProvider('invalidServices')]
    public function testPresentServiceMustImplementItsContract(string $id, mixed $value): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $key): bool => $key === $id);
        $container->expects(self::once())->method('get')->with($id)->willReturn($value);

        $this->expectException(InvalidContainerValueException::class);
        $this->expectExceptionMessage($id);
        (new RuleFactoryFactory())(new ContainerValue($container, new Config([], new Environment([]))));
    }

    public static function invalidServices(): iterable
    {
        foreach ([DatabaseInterface::class, MimeTypeDetectorInterface::class, PasswordValidatorInterface::class, ImageMetadataReaderInterface::class] as $id) {
            yield [$id, null];
            yield [$id, false];
            yield [$id, new \stdClass()];
        }
    }
}
