<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Detector\MimeTypeDetectorInterface;
use Componenta\Image\Metadata\ImageMetadataReaderInterface;
use Componenta\Stdlib\PasswordValidatorInterface;
use Componenta\Validation\Factory\RuleFactoryFactory;
use Componenta\Validation\Rule\RuleFactory;
use Cycle\Database\DatabaseInterface;
use InvalidArgumentException;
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

        $factory = (new RuleFactoryFactory())($container);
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

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($id . ' service must implement ' . $id . '.');
        (new RuleFactoryFactory())($container);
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
