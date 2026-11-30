<?php

declare(strict_types=1);

namespace Componenta\Validation\Tests;

use Componenta\Stdlib\Exception\StreamExceptionInterface;
use Componenta\Validation\Field\FieldPath;
use Componenta\Validation\Field\FieldValue;
use Componenta\Validation\Rule\AspectRatio;
use Componenta\Validation\Rule\Image;
use Componenta\Validation\Rule\ImageDimensions;
use Componenta\Validation\Rule\RuleFactory;
use Componenta\Validation\Rule\RuleFailure;
use Componenta\Validation\RuleContext;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

final class ImageRuleContractTest extends TestCase
{
    public function testRasterHeaderDimensionsAndExactAspectRatio(): void
    {
        $png = $this->png(16, 9);
        $factory = new RuleFactory();
        $rules = ['image', 'image_dimensions(16,16,9,9)', 'aspect_ratio(32,18)'];
        foreach ($rules as $definition) {
            $rule = $factory->createRule($definition);
            [$upload, $position] = $this->upload($png, 5);
            self::assertTrue($rule($upload));
            self::assertSame(5, $position->value);
            self::assertTrue($rule->validate(FieldValue::present(FieldPath::fromString('file'), $upload), new RuleContext()));
            self::assertSame(5, $position->value);
        }
        foreach (['image_dimensions(17,null,null,null)', 'image_dimensions(null,15,null,null)', 'image_dimensions(null,null,10,null)', 'image_dimensions(null,null,null,8)', 'aspect_ratio(9,16)', 'aspect_ratio(16,10)'] as $definition) {
            $rule = $factory->createRule($definition);
            [$upload, $position] = $this->upload($png, 3);
            self::assertFalse($rule($upload));
            $result = $rule->validate(FieldValue::present(FieldPath::fromString('file'), $upload), new RuleContext());
            self::assertInstanceOf(RuleFailure::class, $result);
            self::assertSame('file', (string) $result->violations[0]->path);
            self::assertSame(3, $position->value);
        }
    }

    public function testInvalidAndEmptyHeadersAndZeroDimensionsFail(): void
    {
        foreach (['', 'not an image', '<svg width="16" height="9"/>', "CWS\x09ftypavif", $this->png(0, 9), $this->png(16, 0)] as $bytes) {
            [$upload, $position] = $this->upload($bytes);
            self::assertFalse((new Image())($upload));
            self::assertFalse((new ImageDimensions(maxWidth: 100))($upload));
            self::assertFalse((new AspectRatio(16, 9))($upload));
            self::assertSame(0, $position->value);
        }
        self::assertFalse((new Image())('image.png'));
    }

    public function testHeaderInspectionPreservesApplicationErrorHandler(): void
    {
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            foreach (["\xff\xd8\xff\xe1\x00\x20a", "GIF89a", "not an image"] as $bytes) {
                [$upload, $position] = $this->upload($bytes, 2);
                self::assertFalse((new Image())($upload));
                self::assertSame(2, $position->value);
            }
            [$valid, $position] = $this->upload($this->png(16, 9), 3);
            self::assertTrue((new Image())($valid));
            self::assertSame(3, $position->value);

            try {
                trigger_error('original handler sentinel', E_USER_WARNING);
                self::fail('Application error handler was not restored.');
            } catch (\ErrorException $e) {
                self::assertSame('original handler sentinel', $e->getMessage());
            }
        } finally {
            restore_error_handler();
        }
    }

    public function testFailedUploadIsNotRead(): void
    {
        $upload = $this->createMock(UploadedFileInterface::class);
        $upload->method('getError')->willReturn(UPLOAD_ERR_PARTIAL);
        $upload->expects(self::never())->method('getStream');
        self::assertFalse((new Image())($upload));
    }

    public function testInspectionDoesNotConsumeUnseekableStream(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('isSeekable')->willReturn(false);
        $stream->expects(self::never())->method('read');
        $upload = $this->createStub(UploadedFileInterface::class);
        $upload->method('getError')->willReturn(UPLOAD_ERR_OK);
        $upload->method('getStream')->willReturn($stream);
        $this->expectException(RuntimeException::class);
        (new Image())($upload);
    }

    public function testReadFailureRestoresPositionAndPropagates(): void
    {
        [$upload, $position] = $this->upload('broken', 4, true);
        try {
            (new Image())($upload);
            self::fail('Infrastructure failure was swallowed.');
        } catch (StreamExceptionInterface $e) {
            self::assertSame('read failed', $e->getPrevious()?->getMessage());
            self::assertSame(4, $position->value);
        }
    }

    public function testInvalidConstraintsFailAtConstruction(): void
    {
        foreach ([
            'image_dimensions(null)', 'image_dimensions(0)', 'image_dimensions(2,1)',
            'image_dimensions(null,null,2,1)', 'image_dimensions(null,null,null,0)',
            'aspect_ratio(0,1)', 'aspect_ratio(1,0)',
        ] as $definition) {
            try {
                (new RuleFactory())->createRule($definition);
                self::fail('Invalid constraints accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testIndependentInclusiveBoundsAndExactAspectRatio(): void
    {
        [$upload] = $this->upload($this->png(1920, 1080));
        self::assertTrue((new ImageDimensions(minWidth: 1920, maxWidth: 1920, minHeight: 1080, maxHeight: 1080))($upload));
        self::assertFalse((new ImageDimensions(minWidth: 1921))($upload));
        self::assertFalse((new ImageDimensions(maxHeight: 1079))($upload));
        self::assertTrue((new AspectRatio(16, 9))($upload));
        self::assertFalse((new AspectRatio(9, 16))($upload));
        self::assertFalse((new AspectRatio(PHP_INT_MAX, PHP_INT_MAX - 1))($upload));
    }

    public function testHeaderReadIsBounded(): void
    {
        [$upload, $position, $read] = $this->upload(str_repeat('x', 1048577), 7);
        self::assertFalse((new Image())($upload));
        self::assertSame(1048576, $read->value);
        self::assertSame(7, $position->value);
    }

    /** PNG header intentionally without pixel data: rules establish metadata only. */
    private function png(int $width, int $height): string
    {
        $ihdr = 'IHDR' . pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr));
    }

    private function upload(string $bytes, int $offset = 0, bool $fail = false): array
    {
        $position = (object) ['value' => $offset];
        $read = (object) ['value' => 0];
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('isReadable')->willReturn(true);
        $stream->method('isSeekable')->willReturn(true);
        $stream->method('tell')->willReturnCallback(static fn (): int => $position->value);
        $stream->method('rewind')->willReturnCallback(static function () use ($position): void { $position->value = 0; });
        $stream->method('seek')->willReturnCallback(static function (int $offset) use ($position): void { $position->value = $offset; });
        $stream->method('eof')->willReturnCallback(static fn (): bool => $position->value >= strlen($bytes));
        $stream->method('read')->willReturnCallback(static function (int $length) use ($position, $read, $bytes, $fail): string {
            if ($fail) {
                throw new RuntimeException('read failed');
            }
            $chunk = substr($bytes, $position->value, $length);
            $position->value += strlen($chunk);
            $read->value += strlen($chunk);
            return $chunk;
        });
        $upload = $this->createMock(UploadedFileInterface::class);
        $upload->method('getError')->willReturn(UPLOAD_ERR_OK);
        $upload->method('getStream')->willReturn($stream);
        $upload->expects(self::never())->method('getClientMediaType');
        $upload->expects(self::never())->method('getClientFilename');
        return [$upload, $position, $read];
    }
}
