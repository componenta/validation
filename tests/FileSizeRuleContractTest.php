<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Validation\Context;
use Componenta\Validation\Error\ErrorMessageCollectorInterface;
use Componenta\Validation\Rule\FileSize;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UploadedFileInterface;

final class FileSizeRuleContractTest extends TestCase
{
    #[DataProvider('sizes')]
    public function testWholeByteSizeParsing(int|string $size, int $expected): void
    {
        self::assertSame($expected, FileSize::parseSize($size));
    }

    public static function sizes(): iterable
    {
        yield [0, 0];
        yield ['1 MB', 1_000_000];
        yield ['1 MiB', 1_048_576];
        yield ['1.5 KiB', 1536];
        yield [(string) PHP_INT_MAX, PHP_INT_MAX];
    }

    #[DataProvider('invalidSizes')]
    public function testFactoryRejectsNonRepresentableSizes(string $size): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new RuleFactory())->createNamed('file_size', [$size]);
    }

    public static function invalidSizes(): iterable
    {
        yield ['-1'];
        yield ['1.5 B'];
        yield ['0.1 KiB'];
        yield ['9007199254740992.1 B'];
        yield [PHP_INT_MAX . '0'];
        yield ['1e999'];
        yield ['1e-999'];
        yield ['2mb'];
        yield ["1 B\0"];
    }

    public function testUploadFailureIsCheckedBeforeReadingSize(): void
    {
        $file = $this->createMock(UploadedFileInterface::class);
        $file->method('getError')->willReturn(UPLOAD_ERR_PARTIAL);
        $file->expects(self::never())->method('getSize');
        $rule = new FileSize(max: 1024);
        self::assertFalse($rule($file));
        $errors = RuleHarness::validate($rule, $file, Context::currentPath('upload'));
        self::assertInstanceOf(ErrorMessageCollectorInterface::class, $errors);
        self::assertSame(UploadedFile::UPLOAD_ERROR_MESSAGE_ID, $errors->get('upload')->messageId);
    }

    public function testExplicitZeroMaximumDoesNotBecomeAnUnlimitedUpload(): void
    {
        $factory = new RuleFactory();
        $file = $this->createStub(UploadedFileInterface::class);
        $file->method('getError')->willReturn(UPLOAD_ERR_OK);
        $file->method('getSize')->willReturn(1);
        self::assertFalse($factory->createRule('file(0)')($file));
        self::assertTrue($factory->createRule('file:0')($file));
    }
}
